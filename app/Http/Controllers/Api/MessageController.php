<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\EditMessageRequest;
use App\Http\Requests\SendMessageRequest;
use App\Http\Resources\MessageResource;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageRead;
use App\Models\Star;
use App\Services\Messaging\AttachmentService;
use App\Services\Messaging\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Message lifecycle endpoints: list, send, edit, delete (tombstone), read,
// and star. All access is gated by channel membership.
class MessageController extends Controller
{
    public function __construct(
        private readonly MessageService $messages,
        private readonly AttachmentService $attachments,
    ) {}

    public function index(Request $request, Channel $channel): JsonResponse
    {
        $this->authorizeView($request, $channel);

        $perPage = min((int) $request->integer('per_page', 50), 100);

        $messages = $channel->messages()
            ->with(['sender:id,display_name,username,department_id', 'attachments'])
            ->orderByDesc('sequence')
            ->paginate($perPage);

        // Mark delivered messages as read for this viewer.
        $this->markRead($request, $channel);

        return $this->ok([
            'messages' => MessageResource::collection($messages->items()),
            'pagination' => [
                'current_page' => $messages->currentPage(),
                'last_page' => $messages->lastPage(),
                'total' => $messages->total(),
            ],
        ]);
    }

    public function store(SendMessageRequest $request): JsonResponse
    {
        $channel = Channel::findOrFail($request->integer('channel_id'));

        if ($request->user()->cannot('post', $channel)) {
            abort(403, 'You cannot post in this channel.');
        }

        $message = $this->messages->send(
            $request->user(),
            $channel,
            (string) $request->input('body', ''),
            [
                'type' => $request->input('type'),
                'dedup_key' => $request->input('dedup_key'),
            ]
        );

        if ($request->hasFile('attachment')) {
            $this->attachments->store($message, $request->file('attachment'));
            $message->load('attachments');
        }

        return $this->ok(new MessageResource($message->load('sender')), 'Message sent.', 201);
    }

    public function update(EditMessageRequest $request, Message $message): JsonResponse
    {
        $updated = $this->messages->edit($request->user(), $message, $request->string('body'));

        return $this->ok(new MessageResource($updated->load('sender')), 'Message updated.');
    }

    public function destroy(Request $request, Message $message): JsonResponse
    {
        $deleted = $this->messages->delete($request->user(), $message);

        return $this->ok(new MessageResource($deleted->load('sender')), 'Message deleted.');
    }

    public function star(Request $request, Message $message): JsonResponse
    {
        // A user may only star a message in a channel they can view; otherwise a
        // valid (out-of-band) message id would leak existence/access.
        $this->authorizeMessageView($request, $message);

        Star::firstOrCreate([
            'user_id' => $request->user()->id,
            'message_id' => $message->id,
        ]);

        return $this->ok(null, 'Message starred.', 201);
    }

    public function unstar(Request $request, Message $message): JsonResponse
    {
        $this->authorizeMessageView($request, $message);

        Star::query()
            ->where('user_id', $request->user()->id)
            ->where('message_id', $message->id)
            ->delete();

        return $this->ok(null, 'Message unstarred.');
    }

    private function markRead(Request $request, Channel $channel): void
    {
        MessageRead::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->whereIn('message_id', $channel->messages()->select('id'))
            ->update(['read_at' => now()]);
    }

    private function authorizeView(Request $request, Channel $channel): void
    {
        if ($request->user()->cannot('view', $channel)) {
            abort(403, 'You do not have access to this channel.');
        }
    }

    private function authorizeMessageView(Request $request, Message $message): void
    {
        $channel = $message->channel()->first();
        if ($channel === null || $request->user()->cannot('view', $channel)) {
            abort(403, 'You do not have access to this message.');
        }
    }
}
