<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChannelResource;
use App\Models\Channel;
use App\Services\Messaging\ChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Channel listing, membership, mute, and pin management for the authenticated
// user. Visibility is scoped to the user's memberships.
class ChannelController extends Controller
{
    public function __construct(private readonly ChannelService $channels) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $channels = $user->channels()
            ->with('members:id,display_name,username,last_active_at,department_id')
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        return $this->ok(ChannelResource::collection($channels));
    }

    public function show(Request $request, Channel $channel): JsonResponse
    {
        $this->authorizeView($request, $channel);

        $channel->load('members:id,display_name,username,last_active_at,department_id');

        return $this->ok(new ChannelResource($channel));
    }

    public function mute(Request $request, Channel $channel): JsonResponse
    {
        $this->authorizeView($request, $channel);

        $muted = $request->boolean('muted', true);
        $this->channels->setMuted($channel, $request->user(), $muted);

        return $this->ok(['muted' => $muted], 'Channel mute updated.');
    }

    public function pin(Request $request, Channel $channel): JsonResponse
    {
        $this->authorizeView($request, $channel);

        $request->validate(['message_id' => ['required', 'integer', 'exists:messages,id']]);

        $pin = $this->channels->pin($channel, (int) $request->input('message_id'), $request->user());

        return $this->ok(['pin_id' => $pin->id], 'Message pinned.', 201);
    }

    public function unpin(Request $request, Channel $channel): JsonResponse
    {
        $this->authorizeView($request, $channel);

        $request->validate(['message_id' => ['required', 'integer']]);

        $this->channels->unpin($channel, (int) $request->input('message_id'));

        return $this->ok(null, 'Message unpinned.');
    }

    private function authorizeView(Request $request, Channel $channel): void
    {
        if ($request->user()->cannot('view', $channel)) {
            abort(403, 'You do not have access to this channel.');
        }
    }
}
