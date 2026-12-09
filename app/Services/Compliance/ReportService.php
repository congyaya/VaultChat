<?php

namespace App\Services\Compliance;

use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;

// Harassment / policy-violation report workflow: submitted -> triage ->
// investigation -> resolved. Retained independently of message retention.
class ReportService
{
    public function __construct(private readonly AuditService $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function submit(User $reporter, array $data): Report
    {
        $report = Report::create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $data['reported_user_id'] ?? null,
            'message_id' => $data['message_id'] ?? null,
            'channel_id' => $data['channel_id'] ?? null,
            'category' => $data['category'],
            'description' => $data['description'],
            'status' => ReportStatus::Submitted->value,
        ]);

        $this->audit->record('report_submitted', $reporter->id, Report::class, $report->id, [
            'category' => $report->category,
        ]);

        return $report;
    }

    public function transition(Report $report, User $actor, ReportStatus $next, ?string $note = null, ?string $resolution = null): Report
    {
        if (! $actor->isAdmin()) {
            throw DomainException::forbidden('Only administrators can update reports.');
        }

        $current = $report->status();
        if (! $current->canTransitionTo($next)) {
            throw DomainException::unprocessable("Cannot move report from {$current->value} to {$next->value}.");
        }

        return DB::transaction(function () use ($report, $actor, $next, $note, $resolution) {
            $report->status = $next->value;
            $report->handled_by = $actor->id;

            match ($next) {
                ReportStatus::Triage => $report->triaged_at = now(),
                ReportStatus::Investigation => $report->investigated_at = now(),
                ReportStatus::Resolved => $report->resolved_at = now(),
                default => null,
            };

            if ($note !== null) {
                $report->investigation_notes = trim(($report->investigation_notes ? $report->investigation_notes."\n" : '').$note);
            }
            if ($resolution !== null) {
                $report->resolution = $resolution;
            }

            $report->save();

            $this->audit->record('report_'.$next->value, $actor->id, Report::class, $report->id);

            return $report->refresh();
        });
    }
}
