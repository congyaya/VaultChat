<?php

namespace VaultChat\UnitTests;

use App\Enums\ReportStatus;
use App\Enums\TaskStatus;

// State-machine guarantees for the report and task workflows. Pure logic, no DB.
class StateMachineTest extends TestCase
{
    public function test_report_submitted_only_advances_to_triage(): void
    {
        $this->assertSame([ReportStatus::Triage], ReportStatus::Submitted->allowedNext());
        $this->assertTrue(ReportStatus::Submitted->canTransitionTo(ReportStatus::Triage));
        $this->assertFalse(ReportStatus::Submitted->canTransitionTo(ReportStatus::Resolved));
    }

    public function test_report_resolved_is_terminal(): void
    {
        $this->assertSame([], ReportStatus::Resolved->allowedNext());
        $this->assertFalse(ReportStatus::Resolved->canTransitionTo(ReportStatus::Triage));
    }

    public function test_report_triage_can_branch_to_investigation_or_resolved(): void
    {
        $this->assertTrue(ReportStatus::Triage->canTransitionTo(ReportStatus::Investigation));
        $this->assertTrue(ReportStatus::Triage->canTransitionTo(ReportStatus::Resolved));
    }

    public function test_task_requested_can_be_accepted_or_declined_only(): void
    {
        $this->assertEqualsCanonicalizing(
            [TaskStatus::Accepted, TaskStatus::Declined],
            TaskStatus::Requested->allowedNext()
        );
        $this->assertFalse(TaskStatus::Requested->canTransitionTo(TaskStatus::Confirmed));
    }

    public function test_task_terminal_states_have_no_transitions(): void
    {
        foreach ([TaskStatus::Confirmed, TaskStatus::Declined, TaskStatus::Resolved] as $terminal) {
            $this->assertTrue($terminal->isTerminal());
            $this->assertSame([], $terminal->allowedNext());
        }
    }

    public function test_task_dispute_only_resolves(): void
    {
        $this->assertSame([TaskStatus::Resolved], TaskStatus::Disputed->allowedNext());
        $this->assertFalse(TaskStatus::Disputed->isTerminal());
    }
}
