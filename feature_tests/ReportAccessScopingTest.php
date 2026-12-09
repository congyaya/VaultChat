<?php

namespace VaultChat\FeatureTests;

use App\Enums\ReportStatus;
use App\Models\Channel;
use App\Models\Department;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Regression for Item 1 / issue #11: the member-facing report listing must be
// scoped by role. A Department Admin previously received the entire report
// queue org-wide; it must now be limited to their own department, a Member to
// their own submissions, and only a Super Admin sees everything.
class ReportAccessScopingTest extends TestCase
{
    use RefreshDatabase;

    private Department $deptA;
    private Department $deptB;
    private Channel $channelA;
    private Channel $channelB;
    private Report $reportA;
    private Report $reportB;
    private User $memberA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->deptA = Department::factory()->create();
        $this->deptB = Department::factory()->create();

        $this->channelA = Channel::factory()->create(['department_id' => $this->deptA->id]);
        $this->channelB = Channel::factory()->create(['department_id' => $this->deptB->id]);

        $this->memberA = User::factory()->create(['department_id' => $this->deptA->id]);
        $this->joinChannel($this->channelA, $this->memberA);

        $this->reportA = Report::create([
            'reporter_id' => $this->memberA->id,
            'channel_id' => $this->channelA->id,
            'category' => 'harassment',
            'description' => 'Report against a channel in department A.',
            'status' => ReportStatus::Submitted->value,
        ]);

        $other = User::factory()->create(['department_id' => $this->deptB->id]);
        $this->reportB = Report::create([
            'reporter_id' => $other->id,
            'channel_id' => $this->channelB->id,
            'category' => 'policy',
            'description' => 'Report against a channel in department B.',
            'status' => ReportStatus::Submitted->value,
        ]);
    }

    public function test_super_admin_sees_all_reports(): void
    {
        $super = User::factory()->superAdmin()->create();

        $ids = $this->actingAs($super, 'sanctum')
            ->getJson('/api/reports')
            ->assertOk()
            ->json('data.*.id');

        $this->assertContains($this->reportA->id, $ids);
        $this->assertContains($this->reportB->id, $ids);
    }

    public function test_department_admin_sees_only_own_department_reports(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => $this->deptA->id,
        ]);

        $ids = $this->actingAs($deptAdmin, 'sanctum')
            ->getJson('/api/reports')
            ->assertOk()
            ->json('data.*.id');

        $this->assertContains($this->reportA->id, $ids);
        $this->assertNotContains($this->reportB->id, $ids);
    }

    public function test_member_sees_only_their_own_reports(): void
    {
        // A second member in department A who submitted nothing must see none of
        // the existing reports, proving scoping is by reporter, not department.
        $stranger = User::factory()->create(['department_id' => $this->deptA->id]);

        $this->actingAs($stranger, 'sanctum')
            ->getJson('/api/reports')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $ids = $this->actingAs($this->memberA, 'sanctum')
            ->getJson('/api/reports')
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$this->reportA->id], $ids);
    }
}
