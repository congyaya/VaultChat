<?php

namespace App\Livewire;

use App\Models\Channel;
use App\Services\Messaging\ChannelService;
use App\Services\Messaging\PresenceService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

// Channel rail: lists the conversations the user belongs to, with unread badges
// and (for direct chats) the counterpart's presence.
class Sidebar extends Component
{
    public ?int $activeChannelId = null;

    public function selectChannel(int $channelId): void
    {
        $this->activeChannelId = $channelId;
        $this->dispatch('channelSelected', channelId: $channelId);
    }

    // A counters push (SSE or poll) means unread totals may have changed; the
    // component simply re-renders and recomputes the badges.
    #[On('vaultchat:counters')]
    #[On('messageSent')]
    public function refresh(): void
    {
        // No state change required; presence and unread are derived in render().
    }

    public function render(ChannelService $channels, PresenceService $presence)
    {
        $user = Auth::user();

        $list = $user->channels()
            ->with('members:id,display_name,username,last_active_at,department_id')
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->map(function (Channel $channel) use ($channels, $presence, $user) {
                $other = $channel->isDirect()
                    ? $channel->members->firstWhere('id', '!=', $user->id)
                    : null;

                return [
                    'id' => $channel->id,
                    'name' => $other?->display_name ?? $channel->name,
                    'type' => $channel->type,
                    'unread' => $channels->unreadCount($channel, $user),
                    'presence' => $other !== null ? $presence->stateFor($other) : null,
                    'muted' => $channel->members->firstWhere('id', $user->id)?->pivot?->muted_at !== null,
                ];
            });

        return view('livewire.sidebar', ['channels' => $list]);
    }
}
