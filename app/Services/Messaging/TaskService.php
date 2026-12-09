<?php

namespace App\Services\Messaging;

use App\Enums\MessageType;
use App\Enums\TaskStatus;
use App\Models\Channel;
use App\Models\Message;
use App\Models\Task;
use App\Models\TaskEvent;
use App\Models\User;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

// Conversation-task collaboration lifecycle. Promotes a message into a tracked
// action item and drives the validated state machine (see TaskStatus).
class TaskService
{
    /**
     * Promote a message into a tracked task (status: requested).
     */
    public function promote(User $requester, Message $message, int $assigneeId, string $title, ?string $description = null): Task
    {
        if ($assigneeId === $requester->id) {
            throw DomainException::unprocessable('A task must be assigned to a different user.');
        }

        return DB::transaction(function () use ($requester, $message, $assigneeId, $title, $description) {
            $task = Task::create([
                'channel_id' => $message->channel_id,
                'origin_message_id' => $message->id,
                'requester_id' => $requester->id,
                'assignee_id' => $assigneeId,
                'title' => $title,
                'description' => $description,
                'status' => TaskStatus::Requested->value,
            ]);

            $this->logEvent($task, $requester, 'transition', null, TaskStatus::Requested->value, 'Task requested.');
            $this->emitCard($task);

            return $task;
        });
    }

    /**
     * Apply a status transition, validating it against the state machine and
     * verifying the actor is permitted to make that particular transition.
     */
    public function transition(Task $task, User $actor, TaskStatus $next, ?string $note = null): Task
    {
        $current = $task->status();

        if (! $current->canTransitionTo($next)) {
            throw DomainException::unprocessable(
                "Cannot move task from {$current->value} to {$next->value}."
            );
        }

        $this->assertActorMayTransition($task, $actor, $next);

        return DB::transaction(function () use ($task, $actor, $current, $next, $note) {
            $task->status = $next->value;
            $this->stampTimestamp($task, $next);
            $task->save();

            $this->logEvent($task, $actor, 'transition', $current->value, $next->value, $note);

            // A dispute flags the thread for admin review via a system message.
            if ($next === TaskStatus::Disputed) {
                $this->flagForAdminReview($task, $actor);
            }

            $this->emitCard($task);

            return $task->refresh();
        });
    }

    /**
     * Record a milestone or progress update without changing status.
     */
    public function addUpdate(Task $task, User $actor, string $type, string $note): TaskEvent
    {
        if (! in_array($type, ['milestone', 'progress', 'note'], true)) {
            throw DomainException::unprocessable('Invalid task update type.');
        }

        return DB::transaction(function () use ($task, $actor, $type, $note) {
            $event = $this->logEvent($task, $actor, $type, null, null, $note);

            // Render the update as a structured in-thread card so both
            // participants see milestone / progress / note updates inline,
            // not just as silent TaskEvent rows (issue #4).
            $this->emitUpdateCard($task, $actor, $type, $note);

            return $event;
        });
    }

    // ---- internals ---------------------------------------------------------

    private function assertActorMayTransition(Task $task, User $actor, TaskStatus $next): void
    {
        $isRequester = $actor->id === $task->requester_id;
        $isAssignee = $actor->id === $task->assignee_id;
        // An admin's authority is scoped to the task's channel/department; a
        // global admin flag must NOT grant control over an unrelated task.
        $isScopedAdmin = $this->isScopedAdmin($task, $actor);

        if (! $isRequester && ! $isAssignee && ! $isScopedAdmin) {
            throw DomainException::forbidden('You are not a participant in this task.');
        }

        match ($next) {
            // Only the assignee accepts/declines a request or marks delivery.
            TaskStatus::Accepted, TaskStatus::Declined, TaskStatus::Delivered, TaskStatus::InProgress =>
                $this->require($isAssignee, 'Only the assignee can perform this action.'),
            // Only the requester confirms completion.
            TaskStatus::Confirmed =>
                $this->require($isRequester, 'Only the requester can confirm delivery.'),
            // Either participant may raise a dispute.
            TaskStatus::Disputed =>
                $this->require($isRequester || $isAssignee, 'Only participants can dispute a task.'),
            // Only a channel-scoped admin resolves a dispute.
            TaskStatus::Resolved =>
                $this->require($isScopedAdmin, 'Only an admin can resolve a dispute.'),
            default => null,
        };
    }

    /**
     * Whether the actor is an admin whose authority covers this task's channel
     * (Department Admin over their own department, or Super Admin via
     * Gate::before). Channel-less tasks fall back to a global admin check.
     */
    private function isScopedAdmin(Task $task, User $actor): bool
    {
        $channel = $task->channel()->first();

        if ($channel === null) {
            return $actor->isSuperAdmin();
        }

        return Gate::forUser($actor)->allows('administer', $channel);
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw DomainException::forbidden($message);
        }
    }

    private function stampTimestamp(Task $task, TaskStatus $next): void
    {
        match ($next) {
            TaskStatus::Accepted => $task->accepted_at = now(),
            TaskStatus::Delivered => $task->delivered_at = now(),
            TaskStatus::Confirmed => $task->confirmed_at = now(),
            TaskStatus::Disputed => $task->disputed_at = now(),
            TaskStatus::Resolved => $task->resolved_at = now(),
            default => null,
        };
    }

    private function logEvent(Task $task, User $actor, string $type, ?string $from, ?string $to, ?string $note): TaskEvent
    {
        return TaskEvent::create([
            'task_id' => $task->id,
            'actor_id' => $actor->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);
    }

    /**
     * Render the task as a structured card message inside the thread.
     */
    private function emitCard(Task $task): void
    {
        Message::create([
            'channel_id' => $task->channel_id,
            'sender_id' => $task->requester_id,
            'type' => MessageType::TaskCard->value,
            'body_ciphertext' => null,
            'body_iv' => null,
            'body_length' => 0,
            'fingerprint' => hash('sha256', 'task_card|'.$task->id.'|'.$task->status.'|'.now()->valueOf()),
            'delivered_at' => now(),
            'meta' => [
                'task_id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
                'assignee_id' => $task->assignee_id,
                'requester_id' => $task->requester_id,
            ],
        ]);
    }

    /**
     * Render a milestone / progress / note update as a structured in-thread
     * task card. Carries the update kind and note so the conversation renderer
     * can present it inline alongside transition cards (issue #4).
     */
    private function emitUpdateCard(Task $task, User $actor, string $type, string $note): void
    {
        Message::create([
            'channel_id' => $task->channel_id,
            'sender_id' => $actor->id,
            'type' => MessageType::TaskCard->value,
            'body_ciphertext' => null,
            'body_iv' => null,
            'body_length' => 0,
            'fingerprint' => hash('sha256', 'task_update|'.$task->id.'|'.$type.'|'.now()->valueOf()),
            'delivered_at' => now(),
            'meta' => [
                'task_id' => $task->id,
                'title' => $task->title,
                'status' => $task->status,
                'assignee_id' => $task->assignee_id,
                'requester_id' => $task->requester_id,
                'event' => $type,
                'note' => $note,
            ],
        ]);
    }

    private function flagForAdminReview(Task $task, User $actor): void
    {
        Message::create([
            'channel_id' => $task->channel_id,
            'sender_id' => $actor->id,
            'type' => MessageType::System->value,
            'body_length' => 0,
            'fingerprint' => hash('sha256', 'dispute|'.$task->id.'|'.now()->valueOf()),
            'delivered_at' => now(),
            'meta' => [
                'system' => 'task_disputed',
                'task_id' => $task->id,
                'flagged_for_admin' => true,
            ],
        ]);
    }
}
