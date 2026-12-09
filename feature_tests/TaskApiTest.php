<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;
use App\Services\Messaging\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for task creation (promote a message) and posting
// an in-thread task update. Read/transition authorization is proven in
// TaskAuthorizationTest; this suite covers the create + update success contracts.
class TaskApiTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;
    private User $requester;
    private User $assignee;
    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $dept->id]);

        $this->requester = User::factory()->create(['department_id' => $dept->id]);
        $this->assignee = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($this->channel, $this->requester);
        $this->joinChannel($this->channel, $this->assignee);

        $this->message = Message::factory()->withBody('Please handle this')->create([
            'channel_id' => $this->channel->id,
            'sender_id' => $this->requester->id,
        ]);
    }

    public function test_member_can_promote_a_message_into_a_task(): void
    {
        $response = $this->actingAs($this->requester, 'sanctum')
            ->postJson('/api/tasks', [
                'message_id' => $this->message->id,
                'assignee_id' => $this->assignee->id,
                'title' => 'Follow up with the client',
            ])
            ->assertCreated()
            ->assertJsonPath('msg', 'Task created.')
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.assignee_id', $this->assignee->id)
            ->assertJsonPath('data.requester_id', $this->requester->id);

        $this->assertDatabaseHas('tasks', [
            'id' => $response->json('data.id'),
            'channel_id' => $this->channel->id,
            'status' => 'requested',
        ]);
    }

    public function test_participant_can_post_a_task_update(): void
    {
        $task = $this->app->make(TaskService::class)->promote(
            $this->requester,
            $this->message,
            $this->assignee->id,
            'Follow up with the client',
        );

        $this->actingAs($this->assignee, 'sanctum')
            ->postJson("/api/tasks/{$task->id}/updates", [
                'type' => 'progress',
                'note' => 'Started reviewing the request.',
            ])
            ->assertCreated()
            ->assertJsonPath('msg', 'Update added.')
            ->assertJsonPath('data.id', $task->id);

        $this->assertDatabaseHas('task_events', [
            'task_id' => $task->id,
            'type' => 'progress',
            'actor_id' => $this->assignee->id,
        ]);
    }
}
