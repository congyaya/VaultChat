<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;
use App\Services\Messaging\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Regression for Item 2 object-level authorization on task endpoints: only the
// requester, the assignee, or an admin scoped to the task's channel/department
// may read or drive a task. An admin of an unrelated department must be
// rejected, closing the cross-tenant access gap.
class TaskAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Channel $channel;
    private User $requester;
    private User $assignee;
    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $this->dept->id]);

        $this->requester = User::factory()->create(['department_id' => $this->dept->id]);
        $this->assignee = User::factory()->create(['department_id' => $this->dept->id]);
        $this->joinChannel($this->channel, $this->requester);
        $this->joinChannel($this->channel, $this->assignee);

        $message = Message::factory()->withBody('Please handle this')->create([
            'channel_id' => $this->channel->id,
            'sender_id' => $this->requester->id,
        ]);

        $this->task = $this->app->make(TaskService::class)->promote(
            $this->requester,
            $message,
            $this->assignee->id,
            'Follow up with the client',
        );
    }

    public function test_participant_can_view_task(): void
    {
        $this->actingAs($this->assignee, 'sanctum')
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->task->id);
    }

    public function test_unrelated_member_cannot_view_task(): void
    {
        $stranger = User::factory()->create(['department_id' => $this->dept->id]);
        $this->joinChannel($this->channel, $stranger);

        $this->actingAs($stranger, 'sanctum')
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertForbidden();
    }

    public function test_admin_of_other_department_cannot_view_or_transition_task(): void
    {
        $foreignAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        $this->actingAs($foreignAdmin, 'sanctum')
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertForbidden();

        $this->actingAs($foreignAdmin, 'sanctum')
            ->postJson("/api/tasks/{$this->task->id}/transition", ['status' => 'accepted'])
            ->assertForbidden();
    }

    public function test_channel_scoped_department_admin_can_view_task(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => $this->dept->id,
        ]);

        $this->actingAs($deptAdmin, 'sanctum')
            ->getJson("/api/tasks/{$this->task->id}")
            ->assertOk();
    }

    public function test_assignee_can_accept_task(): void
    {
        $this->actingAs($this->assignee, 'sanctum')
            ->postJson("/api/tasks/{$this->task->id}/transition", ['status' => 'accepted'])
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
    }
}
