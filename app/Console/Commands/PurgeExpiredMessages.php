<?php

namespace App\Console\Commands;

use App\Jobs\PurgeExpiredMessagesJob;
use App\Services\Compliance\RetentionService;
use Illuminate\Console\Command;

// On-demand or scheduled retention purge. With --sync the purge runs inline and
// reports the count (used by tests); otherwise it is queued for the worker.
class PurgeExpiredMessages extends Command
{
    protected $signature = 'vaultchat:retention-purge {--sync : Run the purge inline instead of queueing it}';

    protected $description = 'Purge messages that have exceeded their channel retention window';

    public function handle(RetentionService $retention): int
    {
        if ($this->option('sync')) {
            $purged = $retention->purge();
            $this->info("Retention purge complete: {$purged} message(s) removed.");

            return self::SUCCESS;
        }

        PurgeExpiredMessagesJob::dispatch();
        $this->info('Retention purge job dispatched to the queue.');

        return self::SUCCESS;
    }
}
