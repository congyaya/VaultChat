<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Services\Compliance\ReportService;
use App\Support\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Administrator report triage: list the full queue, inspect a report, and move
// it through the submitted -> triage -> investigation -> resolved workflow.
class ReportAdminController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        $query = Report::query()->with(['reporter:id,display_name', 'reportedUser:id,display_name'])->latest();

        // Tenant isolation: a Department Admin only sees reports raised against
        // channels in their own department; a Super Admin sees the full queue.
        if (! $actor->isSuperAdmin()) {
            $query->whereHas('channel', fn ($q) => $q->where('department_id', $actor->department_id));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $reports = $query->limit(500)->get();

        return $this->ok($reports->map(fn (Report $r) => $this->present($r)));
    }

    public function show(Request $request, Report $report): JsonResponse
    {
        $this->authorizeDepartment($request, $report);

        $report->load(['reporter:id,display_name', 'reportedUser:id,display_name']);

        return $this->ok($this->present($report, detailed: true));
    }

    public function transition(Request $request, Report $report): JsonResponse
    {
        $this->authorizeDepartment($request, $report);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:submitted,triage,investigation,resolved'],
            'note' => ['nullable', 'string', 'max:5000'],
            'resolution' => ['nullable', 'string', 'max:5000'],
        ]);

        $next = ReportStatus::tryFrom($validated['status']);
        if ($next === null) {
            throw DomainException::unprocessable('Unknown report status.');
        }

        $report = $this->reports->transition(
            $report,
            $request->user(),
            $next,
            $validated['note'] ?? null,
            $validated['resolution'] ?? null,
        );

        return $this->ok($this->present($report, detailed: true), 'Report updated.');
    }

    /**
     * Reject access when a Department Admin attempts to inspect or act on a
     * report that belongs to another department. Super Admins are unrestricted.
     */
    private function authorizeDepartment(Request $request, Report $report): void
    {
        $actor = $request->user();

        if ($actor->isSuperAdmin()) {
            return;
        }

        $report->loadMissing('channel:id,department_id');

        if ($report->channel === null
            || $report->channel->department_id === null
            || (int) $report->channel->department_id !== (int) $actor->department_id) {
            abort(403, 'This report belongs to another department.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Report $report, bool $detailed = false): array
    {
        $base = [
            'id' => $report->id,
            'category' => $report->category,
            'status' => $report->status,
            'reporter' => $report->reporter?->display_name,
            'reported_user' => $report->reportedUser?->display_name,
            'created_at' => $report->created_at?->format('m/d/Y H:i'),
        ];

        if (! $detailed) {
            return $base;
        }

        return $base + [
            'description' => $report->description,
            'message_id' => $report->message_id,
            'channel_id' => $report->channel_id,
            'investigation_notes' => $report->investigation_notes,
            'resolution' => $report->resolution,
            'handled_by' => $report->handled_by,
            'allowed_next' => array_map(
                fn (ReportStatus $s) => $s->value,
                $report->status()->allowedNext(),
            ),
        ];
    }
}
