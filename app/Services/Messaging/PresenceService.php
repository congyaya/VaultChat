<?php

namespace App\Services\Messaging;

use App\Models\User;
use Carbon\CarbonInterface;

// Derives presence (online/away/offline) from last activity, and records
// heartbeats. A user inactive beyond the configured threshold is "away".
class PresenceService
{
    public function heartbeat(User $user): void
    {
        $user->forceFill(['last_active_at' => now()])->save();
    }

    /**
     * Presence state: online | away | offline.
     */
    public function state(?CarbonInterface $lastActiveAt): string
    {
        if ($lastActiveAt === null) {
            return 'offline';
        }

        $threshold = (int) config('vaultchat.presence.inactivity_minutes');
        $minutes = $lastActiveAt->diffInMinutes(now());

        if ($minutes <= $threshold) {
            return 'online';
        }

        // Beyond the inactivity threshold: away for a while, then offline.
        if ($minutes <= $threshold * 4) {
            return 'away';
        }

        return 'offline';
    }

    public function stateFor(User $user): string
    {
        return $this->state($user->last_active_at);
    }
}
