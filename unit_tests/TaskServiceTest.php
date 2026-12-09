<?php

namespace VaultChat\UnitTests;

use App\Enums\TaskStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\TaskService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Conversation-task lifecycle: promotion, validated transitions, and the
// actor-permission rules enforced by the service.
class TaskServiceTest extends TestCase
{
    use RefreshDatabase;

    private TaskService $tasks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tasks = $this->app->make(TaskService::class);
    }

    /**
     * @return array{0: User, 1: User, 2: Message}
     */
    private function scenario(): array
    {
        $requester = User::factory()->create();
        $assignee = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->members()->attach($requester->id, ['channel_role' => 'member']);
        $channel->members()->attach($assignee->id, ['channel_role' => 'member']);

        $message = Message::factory()->create([
            'channel_id' => $channel->id,
            'sender_id' => $requester->id,
        ]);

        return [$requester, $assignee, $message];
    }

    public function test_promote_creates_requested_task(): void
    {
        [$requester, $assignee, $message] = $this->scenario();

        $task = $this->tasks->promote($requester, $message, $assignee->id, 'Review contract');

        $this->assertSame(TaskStatus::Requested->value, $task->status);
        $this->assertSame($assignee->id, $task->assignee_id);
    }

    public function test_cannot_assign_task_to_self(): void
    {
        [$requester, , $message] = $this->scenario();

        $this->expectException(DomainException::class);
        $this->tasks->promote($requester, $message, $requester->id, 'Self task');
    }

    public function test_assignee_accepts_then_delivers_and_requester_confirms(): void
    {
        [$requester, $assignee, $message] = $this->scenario();
        $task = $this->tasks->promote($requester, $message, $assignee->id, 'Review contract');

        $task = $this->tasks->transition($task, $assignee, TaskStatus::Accepted);
        $this->assertSame(TaskStatus::Accepted->value, $task->status);

        $task = $this->tasks->transition($task, $assignee, TaskStatus::Delivered);
        $this->assertSame(TaskStatus::Delivered->value, $task->status);

        $task = $this->tasks->transition($task, $requester, TaskStatus::Confirmed);
        $this->assertSame(TaskStatus::Confirmed->value, $task->status);
    }

    public function test_requester_cannot_accept_their_own_request(): void
    {
        [$requester, $assignee, $message] = $this->scenario();
        $task = $this->tasks->promote($requester, $message, $assignee->id, 'Review contract');

        $this->expectException(DomainException::class);
        // Only the assignee may accept.
        $this->tasks->transition($task, $requester, TaskStatus::Accepted);
    }

    public function test_illegal_transition_is_rejected(): void
    {
        [$requester, $assignee, $message] = $this->scenario();
        $task = $this->tasks->promote($requester, $message, $assignee->id, 'Review contract');

        $this->expectException(DomainException::class);
        // Cannot jump straight from requested to confirmed.
        $this->tasks->transition($task, $requester, TaskStatus::Confirmed);
    }
}
