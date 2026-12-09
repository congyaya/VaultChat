<?php

namespace App\Http\Controllers\Api;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Task;
use App\Services\Messaging\TaskService;
use App\Support\DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Conversation-task linking: promote a message to a task and drive its state.
class TaskController extends Controller
{
    public function __construct(private readonly TaskService $tasks) {}

    public function promote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message_id' => ['required', 'integer', 'exists:messages,id'],
            'assignee_id' => ['required', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $message = Message::findOrFail($data['message_id']);
        $channel = $message->channel()->firstOrFail();
        $actor = $request->user();

        // Object-level authz: the requester must be able to view the source
        // message's channel, and the assignee must also belong to that channel
        // so a task cannot be forged across channels the caller cannot see.
        if ($actor->cannot('view', $channel)) {
            throw DomainException::forbidden('You cannot promote a message in this channel.');
        }

        if (! $this->isChannelMember($channel, (int) $data['assignee_id'])) {
            throw DomainException::unprocessable('The assignee must be a member of the channel.');
        }

        $task = $this->tasks->promote(
            $actor,
            $message,
            (int) $data['assignee_id'],
            $data['title'],
            $data['description'] ?? null,
        );

        return $this->ok($this->payload($task), 'Task created.', 201);
    }

    public function transition(Request $request, Task $task): JsonResponse
    {
        $this->authorizeParticipant($request, $task);

        $data = $request->validate([
            'status' => ['required', 'string'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $next = TaskStatus::tryFrom($data['status']);
        if ($next === null) {
            return response()->json(['code' => 422, 'msg' => 'Invalid task status.'], 422);
        }

        $updated = $this->tasks->transition($task, $request->user(), $next, $data['note'] ?? null);

        return $this->ok($this->payload($updated), 'Task updated.');
    }

    public function update(Request $request, Task $task): JsonResponse
    {
        $this->authorizeParticipant($request, $task);

        $data = $request->validate([
            'type' => ['required', 'in:milestone,progress,note'],
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $this->tasks->addUpdate($task, $request->user(), $data['type'], $data['note']);

        return $this->ok($this->payload($task->refresh()), 'Update added.', 201);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        $this->authorizeParticipant($request, $task);

        return $this->ok($this->payload($task->load('events.actor:id,display_name')));
    }

    /**
     * Require the caller to be a task participant (requester or assignee) or an
     * administrator whose authority is scoped to the task's channel. Prevents
     * object-level access to tasks the caller has no relationship with via a
     * guessed/forged task id — including an admin of an unrelated department,
     * who must NOT be able to read or transition arbitrary tasks. Super Admins
     * pass via Gate::before; Department Admins only over their own department.
     */
    private function authorizeParticipant(Request $request, Task $task): void
    {
        $actor = $request->user();

        $isParticipant = $actor->id === $task->requester_id
            || $actor->id === $task->assignee_id;

        if ($isParticipant) {
            return;
        }

        $channel = $task->channel()->first();
        if ($channel !== null && $actor->can('administer', $channel)) {
            return;
        }

        throw DomainException::forbidden('You are not a participant in this task.');
    }

    private function isChannelMember(Channel $channel, int $userId): bool
    {
        return $channel->members()->where('users.id', $userId)->exists();
    }

    private function payload(Task $task): array
    {
        return [
            'id' => $task->id,
            'channel_id' => $task->channel_id,
            'title' => $task->title,
            'description' => $task->description,
            'status' => $task->status,
            'requester_id' => $task->requester_id,
            'assignee_id' => $task->assignee_id,
            'events' => $task->relationLoaded('events') ? $task->events->map(fn ($e) => [
                'type' => $e->type,
                'from' => $e->from_status,
                'to' => $e->to_status,
                'note' => $e->note,
                'actor' => $e->actor?->display_name,
                'at' => $e->created_at?->format('m/d/Y H:i'),
            ]) : [],
        ];
    }
}
