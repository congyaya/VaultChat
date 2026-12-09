<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreReportRequest;
use App\Services\Compliance\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Member-facing report submission and listing of one's own reports.
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function store(StoreReportRequest $request): JsonResponse
    {
        $report = $this->reports->submit($request->user(), $request->validated());

        return $this->ok([
            'id' => $report->id,
            'status' => $report->status,
        ], 'Report submitted.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        // Tenant isolation by role (issue #11):
        //  - Super Admin sees the whole queue.
        //  - Department Admin sees only reports raised against channels in their
        //    own department (previously a dept admin saw every report).
        //  - A Member sees only the reports they personally submitted.
        if ($actor->isSuperAdmin()) {
            $reports = \App\Models\Report::query()->latest()->limit(200)->get();
        } elseif ($actor->isDepartmentAdmin()) {
            $reports = \App\Models\Report::query()
                ->whereHas('channel', fn ($q) => $q->where('department_id', $actor->department_id))
                ->latest()->limit(200)->get();
        } else {
            $reports = \App\Models\Report::query()
                ->where('reporter_id', $actor->id)
                ->latest()->get();
        }

        return $this->ok($reports->map(fn ($r) => [
            'id' => $r->id,
            'category' => $r->category,
            'status' => $r->status,
            'description' => $r->description,
            'created_at' => $r->created_at?->format('m/d/Y H:i'),
        ]));
    }
}
