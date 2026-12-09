<?php

namespace VaultChat\FeatureTests;

use App\Enums\ReportStatus;
use App\Livewire\AdminPanel;
use App\Models\Channel;
use App\Models\Department;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Covers the Livewire admin console governance fixes:
//  - Item 1: a Department Admin cannot force a Super-Admin-only tab and never
//    receives the sensitive-word dictionary data.
//  - Item 7: the report triage workflow records investigation notes and a
//    resolution summary through the same service the admin API uses.
class AdminPanelAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_admin_cannot_force_super_admin_only_tab(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        Livewire::actingAs($deptAdmin)
            ->test(AdminPanel::class)
            ->call('setTab', 'words')
            ->assertForbidden();
    }

    public function test_department_admin_never_receives_sensitive_word_data(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        Livewire::actingAs($deptAdmin)
            ->test(AdminPanel::class)
            ->assertViewHas('words', fn ($words) => $words->isEmpty())
            ->assertViewHas('isSuper', false);
    }

    public function test_super_admin_can_select_words_tab(): void
    {
        $super = User::factory()->superAdmin()->create();

        Livewire::actingAs($super)
            ->test(AdminPanel::class)
            ->call('setTab', 'words')
            ->assertSet('tab', 'words')
            ->assertOk();
    }

    public function test_report_triage_records_note_and_resolution(): void
    {
        $super = User::factory()->superAdmin()->create();
        $dept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $reporter = User::factory()->create(['department_id' => $dept->id]);

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'channel_id' => $channel->id,
            'category' => 'harassment',
            'description' => 'Needs review.',
            'status' => ReportStatus::Submitted->value,
        ]);

        $component = Livewire::actingAs($super)->test(AdminPanel::class);

        // Triage with an investigation note.
        $component->call('selectReport', $report->id)
            ->set('reportNote', 'Opened investigation.')
            ->call('transitionReport', $report->id, 'triage');

        $report->refresh();
        $this->assertSame(ReportStatus::Triage->value, $report->status);
        $this->assertStringContainsString('Opened investigation.', (string) $report->investigation_notes);

        // Resolve with a resolution summary.
        $component->call('selectReport', $report->id)
            ->set('reportResolution', 'Closed: warning issued.')
            ->call('transitionReport', $report->id, 'resolved');

        $report->refresh();
        $this->assertSame(ReportStatus::Resolved->value, $report->status);
        $this->assertSame('Closed: warning issued.', $report->resolution);
    }

    public function test_department_admin_cannot_triage_other_department_report(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        $otherDept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $otherDept->id]);
        $reporter = User::factory()->create(['department_id' => $otherDept->id]);

        $report = Report::create([
            'reporter_id' => $reporter->id,
            'channel_id' => $channel->id,
            'category' => 'policy',
            'description' => 'Foreign department report.',
            'status' => ReportStatus::Submitted->value,
        ]);

        Livewire::actingAs($deptAdmin)
            ->test(AdminPanel::class)
            ->call('selectReport', $report->id)
            ->assertHasErrors('reports');

        $this->assertSame(ReportStatus::Submitted->value, $report->fresh()->status);
    }
}
