<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

// Marks users whose last activity exceeds the offline threshold as logged-out
// for presence purposes. Presence is derived from last_active_at, so this simply
// reports the sweep; the heavy lifting is the read-time PresenceService::state().
class SweepPresence extends Command
{
    protected $signature = 'vaultchat:presence-sweep';

    protected $description = 'Report users who have gone idle past the presence offline threshold';

    public function handle(): int
    {
        $threshold = (int) config('vaultchat.presence.inactivity_minutes') * 4;
        $cutoff = now()->subMinutes($threshold);

        $idle = User::query()
            ->whereNotNull('last_active_at')
            ->where('last_active_at', '<', $cutoff)
            ->count();

        $this->info("Presence sweep complete: {$idle} user(s) now offline.");

        return self::SUCCESS;
    }
}
