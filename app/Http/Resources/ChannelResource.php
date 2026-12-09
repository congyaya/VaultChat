<?php

namespace App\Http\Resources;

use App\Services\Messaging\ChannelService;
use App\Services\Messaging\PresenceService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property \App\Models\Channel $resource
 */
class ChannelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $channel = $this->resource;
        $viewer = $request->user();

        $unread = $viewer !== null
            ? app(ChannelService::class)->unreadCount($channel, $viewer)
            : 0;

        $presence = null;
        if ($channel->isDirect() && $viewer !== null) {
            $other = $channel->members->firstWhere('id', '!=', $viewer->id);
            $presence = $other !== null ? app(PresenceService::class)->stateFor($other) : null;
        }

        return [
            'id' => $channel->id,
            'name' => $this->displayName($channel, $viewer),
            'type' => $channel->type,
            'department_id' => $channel->department_id,
            'unread_count' => $unread,
            'muted' => $this->isMuted($channel, $viewer),
            'presence' => $presence,
            'retention_days' => $channel->retention_days,
            'retention_indefinite' => (bool) $channel->retention_indefinite,
        ];
    }

    private function displayName($channel, $viewer): string
    {
        if ($channel->isDirect() && $viewer !== null && $channel->relationLoaded('members')) {
            $other = $channel->members->firstWhere('id', '!=', $viewer->id);

            return $other?->display_name ?? $channel->name;
        }

        return $channel->name;
    }

    private function isMuted($channel, $viewer): bool
    {
        if ($viewer === null || ! $channel->relationLoaded('members')) {
            return false;
        }

        $me = $channel->members->firstWhere('id', $viewer->id);

        return $me?->pivot?->muted_at !== null;
    }
}
