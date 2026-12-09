<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\ChannelService;
use App\Services\Messaging\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Server-Sent Events stream. Pushes new messages, unread counts, presence, and
// typing signals to the SPA. The client falls back to 3s polling if SSE drops.
class StreamController extends Controller
{
    public function __construct(
        private readonly ChannelService $channels,
        private readonly NotificationService $notifications,
    ) {}

    public function stream(Request $request): StreamedResponse
    {
        $user = $request->user();
        // Cap a single connection's lifetime so workers recycle; the client
        // transparently reconnects (EventSource) or polls as a fallback.
        $maxSeconds = 30;
        $lastId = (int) $request->query('last_id', '0');

        $response = new StreamedResponse(function () use ($user, $lastId, $maxSeconds) {
            $start = time();
            $cursor = $lastId;

            while (! connection_aborted() && (time() - $start) < $maxSeconds) {
                $cursor = $this->emitNewMessages($user, $cursor);
                $this->emitCounters($user);

                @ob_flush();
                @flush();

                // Server-side cadence matches the documented polling fallback.
                sleep((int) config('vaultchat.presence.sse_poll_fallback_seconds'));
            }

            $this->send('end', ['cursor' => $cursor]);
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('X-Accel-Buffering', 'no');
        $response->headers->set('Connection', 'keep-alive');

        return $response;
    }

    /**
     * Poll-once endpoint used by the 3s polling fallback when SSE is unavailable.
     */
    public function poll(Request $request)
    {
        $user = $request->user();
        $cursor = (int) $request->query('last_id', '0');

        $messages = $this->newMessagesQuery($user, $cursor)->get();
        $newCursor = $messages->max('id') ?? $cursor;

        return $this->ok([
            'cursor' => $newCursor,
            'messages' => $messages->map(fn (Message $m) => $this->messagePayload($m))->values(),
            'unread_total' => $this->unreadTotal($user),
            'notifications_unread' => $this->notifications->unreadCount($user),
        ]);
    }

    private function emitNewMessages(User $user, int $cursor): int
    {
        $messages = $this->newMessagesQuery($user, $cursor)->get();

        foreach ($messages as $message) {
            $this->send('message', $this->messagePayload($message));
            $cursor = max($cursor, (int) $message->id);
        }

        return $cursor;
    }

    private function emitCounters(User $user): void
    {
        $this->send('counters', [
            'unread_total' => $this->unreadTotal($user),
            'notifications_unread' => $this->notifications->unreadCount($user),
        ]);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Message>
     */
    private function newMessagesQuery(User $user, int $cursor)
    {
        $channelIds = DB::table('channel_user')->where('user_id', $user->id)->pluck('channel_id');

        return Message::query()
            ->with('sender:id,display_name,username')
            ->whereIn('channel_id', $channelIds)
            ->where('id', '>', $cursor)
            ->orderBy('id');
    }

    private function unreadTotal(User $user): int
    {
        return DB::table('message_reads')
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();
    }

    private function messagePayload(Message $message): array
    {
        return [
            'id' => $message->id,
            'channel_id' => $message->channel_id,
            'sender' => $message->sender?->display_name,
            'type' => $message->type,
            'sent_at_display' => $message->created_at?->format('m/d/Y H:i'),
        ];
    }

    private function send(string $event, array $data): void
    {
        echo 'event: '.$event."\n";
        echo 'data: '.json_encode($data)."\n\n";
    }
}
