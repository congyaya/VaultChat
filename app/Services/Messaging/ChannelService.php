<?php

namespace App\Services\Messaging;

use App\Models\Channel;
use App\Models\Pin;
use App\Models\User;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;

// Channel membership and pin management with hard-cap enforcement.
class ChannelService
{
    /**
     * Add a member, enforcing the channel member cap.
     */
    public function addMember(Channel $channel, User $user, string $channelRole = 'member'): void
    {
        if ($channel->members()->where('users.id', $user->id)->exists()) {
            return; // already a member -> idempotent
        }

        $cap = (int) config('vaultchat.limits.channel_members');

        DB::transaction(function () use ($channel, $user, $channelRole, $cap) {
            // Lock the channel row to make the cap check race-safe.
            DB::table('channels')->where('id', $channel->id)->lockForUpdate()->first();

            $current = $channel->members()->count();
            if ($current >= $cap) {
                throw DomainException::unprocessable("Channel member limit of {$cap} reached.");
            }

            $channel->members()->attach($user->id, ['channel_role' => $channelRole]);
        });
    }

    public function removeMember(Channel $channel, User $user): void
    {
        $channel->members()->detach($user->id);
    }

    /**
     * Pin a message, enforcing the per-channel pin cap.
     */
    public function pin(Channel $channel, int $messageId, User $actor): Pin
    {
        $cap = (int) config('vaultchat.limits.pins_per_channel');

        return DB::transaction(function () use ($channel, $messageId, $actor, $cap) {
            $existing = Pin::query()
                ->where('channel_id', $channel->id)
                ->where('message_id', $messageId)
                ->first();

            if ($existing !== null) {
                return $existing; // idempotent
            }

            $count = Pin::query()->where('channel_id', $channel->id)->count();
            if ($count >= $cap) {
                throw DomainException::unprocessable("Pin limit of {$cap} per channel reached.");
            }

            return Pin::create([
                'channel_id' => $channel->id,
                'message_id' => $messageId,
                'pinned_by' => $actor->id,
            ]);
        });
    }

    public function unpin(Channel $channel, int $messageId): void
    {
        Pin::query()
            ->where('channel_id', $channel->id)
            ->where('message_id', $messageId)
            ->delete();
    }

    public function setMuted(Channel $channel, User $user, bool $muted): void
    {
        $channel->members()->updateExistingPivot($user->id, [
            'muted_at' => $muted ? now() : null,
        ]);
    }

    /**
     * Unread message count for a user in a channel (messages not yet read).
     */
    public function unreadCount(Channel $channel, User $user): int
    {
        return DB::table('messages')
            ->leftJoin('message_reads', function ($join) use ($user) {
                $join->on('messages.id', '=', 'message_reads.message_id')
                    ->where('message_reads.user_id', '=', $user->id);
            })
            ->where('messages.channel_id', $channel->id)
            ->whereNull('messages.deleted_at')
            ->where('messages.sender_id', '!=', $user->id)
            ->whereNull('message_reads.read_at')
            ->count();
    }
}
