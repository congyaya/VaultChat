<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Log;

// Writes append-only audit records and mirrors key events to the compliance
// log channel. The DB trigger guarantees rows can never be updated/deleted.
class AuditService
{
    public function record(
        string $action,
        ?int $actorId = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        array $context = [],
        ?string $ip = null,
    ): AuditLog {
        $entry = AuditLog::create([
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'context' => $context,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);

        Log::channel('compliance')->info('audit.'.$action, [
            'actor_id' => $actorId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'context' => $context,
        ]);

        return $entry;
    }
}
