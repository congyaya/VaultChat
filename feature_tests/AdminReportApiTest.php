<?php

namespace VaultChat\FeatureTests;

use App\Enums\ReportStatus;
use App\Models\Channel;
use App\Models\Department;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for admin report triage: list the queue, inspect
// a single report, and drive a transition. Department scoping is covered in
// ReportAccessScopingTest; this suite runs as a Super Admin to assert the
// success contracts (including the detailed view's allowed_next workflow hints).
class AdminReportApiTest extends TestCase
{
    use RefreshDatabase;

    private User $super;
    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();

        $this->super = User::factory()->superAdmin()->create();

        $dept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $reporter = User::factory()->create(['department_id' => $dept->id]);

        $this->report = Report::create([
            'reporter_id' => $reporter->id,
            'channel_id' => $channel->id,
            'category' => 'harassment',
            'description' => 'Needs review.',
            'status' => ReportStatus::Submitted->value,
        ]);
    }

    public function test_super_admin_lists_the_report_queue(): void
    {
        $this->actingAs($this->super, 'sanctum')
            ->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->report->id)
            ->assertJsonStructure(['data' => [['id', 'category', 'status']]]);
    }

    public function test_super_admin_views_a_single_report(): void
    {
        $this->actingAs($this->super, 'sanctum')
            ->getJson("/api/admin/reports/{$this->report->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->report->id)
            ->assertJsonPath('data.allowed_next', ['triage']);
    }

    public function test_super_admin_can_transition_a_report(): void
    {
        $this->actingAs($this->super, 'sanctum')
            ->postJson("/api/admin/reports/{$this->report->id}/transition", [
                'status' => 'triage',
                'note' => 'Opening triage.',
            ])
            ->assertOk()
            ->assertJsonPath('msg', 'Report updated.')
            ->assertJsonPath('data.status', 'triage');

        $this->assertSame(ReportStatus::Triage->value, $this->report->fresh()->status);
    }
}
