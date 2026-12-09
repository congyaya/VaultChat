<?php

namespace App\Jobs;

use App\Services\Compliance\RetentionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

// Purges messages past their channel's retention window. Dispatched by the
// scheduled vaultchat:retention-purge command onto the database queue, so the
// (potentially long) deletion runs in the queue worker rather than inline.
class PurgeExpiredMessagesJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly ?int $actorId = null) {}

    public function handle(RetentionService $retention): void
    {
        $purged = $retention->purge($this->actorId);

        Log::info('Retention purge completed', ['purged' => $purged]);
    }
}
