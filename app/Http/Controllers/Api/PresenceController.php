<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Services\Messaging\PresenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Presence heartbeats and typing indicators (no external push service).
class PresenceController extends Controller
{
    public function __construct(private readonly PresenceService $presence) {}

    public function heartbeat(Request $request): JsonResponse
    {
        $this->presence->heartbeat($request->user());

        return $this->ok(['state' => 'online'], 'Heartbeat recorded.');
    }

    public function typing(Request $request): JsonResponse
    {
        $request->validate([
            'channel_id' => ['required', 'integer', 'exists:channels,id'],
        ]);

        $channelId = (int) $request->input('channel_id');

        // Membership gate: a typing signal may only be broadcast into a channel
        // the user can actually view. A bare existing channel id is not enough.
        $channel = Channel::findOrFail($channelId);
        if ($request->user()->cannot('view', $channel)) {
            abort(403, 'You do not have access to this channel.');
        }

        $ttl = (int) config('vaultchat.presence.typing_ttl_seconds');
        $userId = $request->user()->id;

        // Transient typing signal stored in the cache, consumed by the SSE stream.
        cache()->put(
            "typing:{$channelId}:{$userId}",
            $request->user()->display_name,
            now()->addSeconds($ttl)
        );

        return $this->ok(null, 'Typing signal sent.');
    }
}
