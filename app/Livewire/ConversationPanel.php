<?php

namespace App\Livewire;

use App\Enums\TaskStatus;
use App\Models\Block;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageRead;
use App\Models\Pin;
use App\Models\Star;
use App\Models\Task;
use App\Services\Compliance\ContactMaskingService;
use App\Services\Compliance\ReportService;
use App\Services\Messaging\ChannelService;
use App\Services\Messaging\MessageService;
use App\Services\Messaging\TaskService;
use App\Support\DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

// The active conversation: renders decrypted (and, across departments, masked)
// messages, marks them read, and exposes edit / delete / pin / star / mute /
// block / report actions. Every message lookup is scoped to the caller's
// channel membership and view access is re-checked in each action AND in
// render() so plaintext is never disclosed from an unauthorized channel.
// Sending is delegated to the nested MessageComposer component.
class ConversationPanel extends Component
{
    public ?int $activeChannelId = null;

    public string $channelName = '';

    public ?int $editingId = null;

    public string $editBody = '';

    public string $flash = '';

    // Inline report composer state.
    public ?int $reportingId = null;

    public string $reportCategory = 'harassment';

    public string $reportReason = '';

    // Inline "promote message to task" composer state.
    public ?int $promotingId = null;

    public string $taskTitle = '';

    public ?int $taskAssigneeId = null;

    public string $taskDescription = '';

    // Inline task milestone/progress/note composer state.
    public ?int $updatingTaskId = null;

    public string $taskUpdateType = 'progress';

    public string $taskUpdateNote = '';

    #[On('channelSelected')]
    public function open(int $channelId): void
    {
        $channel = Channel::findOrFail($channelId);

        if (Auth::user()->cannot('view', $channel)) {
            $this->activeChannelId = null;
            $this->channelName = '';
            $this->addError('channel', 'You do not have access to this conversation.');

            return;
        }

        $this->resetErrorBag();
        $this->activeChannelId = $channel->id;
        $this->channelName = $channel->isDirect()
            ? ($channel->members()->where('users.id', '!=', Auth::id())->first()?->display_name ?? $channel->name)
            : $channel->name;
        $this->editingId = null;
        $this->reportingId = null;
        $this->markRead();
    }

    // A real-time message arrived; refresh if it belongs to the open channel.
    #[On('vaultchat:message')]
    public function onRealtime(array $detail = []): void
    {
        if (($detail['channel_id'] ?? null) === $this->activeChannelId) {
            $this->markRead();
        }
    }

    #[On('messageSent')]
    public function onSent(): void
    {
        $this->markRead();
    }

    public function startEdit(int $messageId): void
    {
        // Scope the lookup to the active, viewable channel and verify ownership
        // BEFORE any decryption so an arbitrary message id cannot leak plaintext.
        $message = $this->messageInActiveChannel($messageId);

        if ($message === null || $message->sender_id !== Auth::id()) {
            $this->addError('edit', 'You cannot edit this message.');

            return;
        }

        $this->editingId = $message->id;
        $this->editBody = app(MessageService::class)->decryptBody($message);
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editBody = '';
    }

    public function saveEdit(MessageService $messages): void
    {
        $message = $this->messageInActiveChannel((int) $this->editingId);

        if ($message === null) {
            $this->addError('edit', 'You cannot edit this message.');

            return;
        }

        try {
            $messages->edit(Auth::user(), $message, $this->editBody);
            $this->flash = 'Message updated.';
        } catch (DomainException $e) {
            $this->addError('edit', $e->getMessage());

            return;
        }

        $this->cancelEdit();
    }

    public function deleteMessage(int $messageId, MessageService $messages): void
    {
        $message = $this->messageInActiveChannel($messageId);

        if ($message === null) {
            $this->addError('edit', 'You cannot delete this message.');

            return;
        }

        try {
            $messages->delete(Auth::user(), $message);
            $this->flash = 'Message deleted.';
        } catch (DomainException $e) {
            $this->addError('edit', $e->getMessage());
        }
    }

    public function togglePin(int $messageId): void
    {
        $channel = $this->activeChannelIfViewable();
        if ($channel === null || $this->messageInActiveChannel($messageId) === null) {
            return;
        }

        $service = app(ChannelService::class);

        $existing = Pin::query()
            ->where('channel_id', $channel->id)
            ->where('message_id', $messageId)
            ->exists();

        try {
            if ($existing) {
                $service->unpin($channel, $messageId);
                $this->flash = 'Message unpinned.';
            } else {
                $service->pin($channel, $messageId, Auth::user());
                $this->flash = 'Message pinned.';
            }
        } catch (DomainException $e) {
            $this->addError('edit', $e->getMessage());
        }
    }

    public function toggleStar(int $messageId): void
    {
        if ($this->messageInActiveChannel($messageId) === null) {
            return;
        }

        $existing = Star::query()
            ->where('user_id', Auth::id())
            ->where('message_id', $messageId)
            ->first();

        if ($existing !== null) {
            $existing->delete();
            $this->flash = 'Removed from starred.';
        } else {
            Star::create(['user_id' => Auth::id(), 'message_id' => $messageId]);
            $this->flash = 'Message starred.';
        }
    }

    public function toggleMute(ChannelService $channels): void
    {
        $channel = $this->activeChannelIfViewable();
        if ($channel === null) {
            return;
        }

        $pivot = $channel->members()->where('users.id', Auth::id())->first()?->pivot;
        $muted = $pivot?->muted_at !== null;

        $channels->setMuted($channel, Auth::user(), ! $muted);
        $this->flash = $muted ? 'Channel unmuted.' : 'Channel muted.';
    }

    public function blockContact(): void
    {
        $channel = $this->activeChannelIfViewable();
        if ($channel === null || ! $channel->isDirect()) {
            $this->addError('edit', 'You can only block a direct contact.');

            return;
        }

        $other = $channel->members()->where('users.id', '!=', Auth::id())->first();
        if ($other === null) {
            return;
        }

        Block::firstOrCreate(['blocker_id' => Auth::id(), 'blocked_id' => $other->id]);
        $this->flash = 'Contact blocked.';
    }

    // ---- Report a message --------------------------------------------------

    public function startReport(int $messageId): void
    {
        if ($this->messageInActiveChannel($messageId) === null) {
            $this->addError('edit', 'You cannot report this message.');

            return;
        }

        $this->reportingId = $messageId;
        $this->reportCategory = 'harassment';
        $this->reportReason = '';
    }

    public function cancelReport(): void
    {
        $this->reportingId = null;
        $this->reportReason = '';
    }

    public function submitReport(ReportService $reports): void
    {
        $message = $this->messageInActiveChannel((int) $this->reportingId);
        if ($message === null) {
            $this->addError('report', 'You cannot report this message.');

            return;
        }

        $this->validate([
            'reportCategory' => ['required', 'in:harassment,policy_violation'],
            'reportReason' => ['required', 'string', 'min:5', 'max:5000'],
        ]);

        try {
            $reports->submit(Auth::user(), [
                'category' => $this->reportCategory,
                'description' => $this->reportReason,
                'reported_user_id' => $message->sender_id,
                'message_id' => $message->id,
                'channel_id' => $message->channel_id,
            ]);
        } catch (DomainException $e) {
            $this->addError('report', $e->getMessage());

            return;
        }

        $this->cancelReport();
        $this->flash = 'Report submitted to compliance.';
    }

    // ---- Conversation-task workflow ----------------------------------------

    // Promote a conversation message into a tracked task. The inline composer
    // collects an assignee (a channel member) plus a title/description.
    public function startPromote(int $messageId): void
    {
        if ($this->messageInActiveChannel($messageId) === null) {
            $this->addError('task', 'You cannot promote this message.');

            return;
        }

        $this->promotingId = $messageId;
        $this->taskTitle = '';
        $this->taskAssigneeId = null;
        $this->taskDescription = '';
        $this->resetErrorBag('task');
    }

    public function cancelPromote(): void
    {
        $this->promotingId = null;
        $this->taskTitle = '';
        $this->taskAssigneeId = null;
        $this->taskDescription = '';
    }

    public function submitPromote(TaskService $tasks): void
    {
        $channel = $this->activeChannelIfViewable();
        $message = $this->messageInActiveChannel((int) $this->promotingId);

        if ($channel === null || $message === null) {
            $this->addError('task', 'You cannot promote this message.');

            return;
        }

        $this->validate([
            'taskTitle' => ['required', 'string', 'max:255'],
            'taskAssigneeId' => ['required', 'integer'],
            'taskDescription' => ['nullable', 'string', 'max:2000'],
        ]);

        // Object-level authz mirrors the API: the assignee must be a member of
        // the source channel so a task cannot be forged across channels.
        if (! $channel->members()->where('users.id', (int) $this->taskAssigneeId)->exists()) {
            $this->addError('task', 'The assignee must be a member of this channel.');

            return;
        }

        try {
            $tasks->promote(
                Auth::user(),
                $message,
                (int) $this->taskAssigneeId,
                $this->taskTitle,
                $this->taskDescription ?: null,
            );
        } catch (DomainException $e) {
            $this->addError('task', $e->getMessage());

            return;
        }

        $this->cancelPromote();
        $this->flash = 'Message promoted to a task.';
        $this->markRead();
    }

    // Drive the task state machine from an in-thread card (accept/decline,
    // start, deliver/confirm, dispute, resolve). The service re-checks the
    // actor's role for the requested transition and throws on a violation.
    public function transitionTask(int $taskId, string $status, TaskService $tasks): void
    {
        $task = $this->taskInActiveChannel($taskId);
        if ($task === null) {
            $this->addError('task', 'You cannot act on this task.');

            return;
        }

        $next = TaskStatus::tryFrom($status);
        if ($next === null) {
            $this->addError('task', 'Unknown task status.');

            return;
        }

        try {
            $tasks->transition($task, Auth::user(), $next);
            $this->flash = 'Task moved to '.str_replace('_', ' ', $next->value).'.';
        } catch (DomainException $e) {
            $this->addError('task', $e->getMessage());
        }
    }

    public function startTaskUpdate(int $taskId): void
    {
        if ($this->taskInActiveChannel($taskId) === null) {
            $this->addError('task', 'You cannot update this task.');

            return;
        }

        $this->updatingTaskId = $taskId;
        $this->taskUpdateType = 'progress';
        $this->taskUpdateNote = '';
        $this->resetErrorBag('task');
    }

    public function cancelTaskUpdate(): void
    {
        $this->updatingTaskId = null;
        $this->taskUpdateNote = '';
    }

    public function submitTaskUpdate(TaskService $tasks): void
    {
        $task = $this->taskInActiveChannel((int) $this->updatingTaskId);
        if ($task === null) {
            $this->addError('task', 'You cannot update this task.');

            return;
        }

        $this->validate([
            'taskUpdateType' => ['required', 'in:milestone,progress,note'],
            'taskUpdateNote' => ['required', 'string', 'max:2000'],
        ]);

        // Only a task participant may post milestone/progress/note updates.
        if (Auth::id() !== $task->requester_id && Auth::id() !== $task->assignee_id) {
            $this->addError('task', 'Only a task participant can post updates.');

            return;
        }

        try {
            $tasks->addUpdate($task, Auth::user(), $this->taskUpdateType, $this->taskUpdateNote);
        } catch (DomainException $e) {
            $this->addError('task', $e->getMessage());

            return;
        }

        $this->cancelTaskUpdate();
        $this->flash = 'Task update posted.';
        $this->markRead();
    }

    /**
     * Fetch a task strictly within the active, viewable channel so a guessed
     * task id from another channel cannot be acted upon.
     */
    private function taskInActiveChannel(int $taskId): ?Task
    {
        $channel = $this->activeChannelIfViewable();
        if ($channel === null) {
            return null;
        }

        return Task::query()
            ->where('channel_id', $channel->id)
            ->whereKey($taskId)
            ->first();
    }

    // ---- Inline compliance notifications -----------------------------------

    // An inline compliance notification carries an explicit acknowledgment
    // workflow: it is NOT auto-read on open (see markRead). Each participant
    // acknowledges via their own read receipt, and both timestamps surface on
    // the card so the acknowledgment is visible to everyone in the thread.
    public function acknowledgeNotification(int $messageId): void
    {
        $message = $this->messageInActiveChannel($messageId);

        if ($message === null || $message->type !== 'notification') {
            return;
        }

        MessageRead::query()
            ->where('message_id', $message->id)
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $this->flash = 'Notification acknowledged.';
        $this->dispatch('conversation-read');
    }

    private function markRead(): void
    {
        if ($this->activeChannelId === null) {
            return;
        }

        // Compliance notifications require an explicit acknowledgment, so they
        // are excluded from the bulk read-on-open sweep.
        MessageRead::query()
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
            ->whereIn('message_id', Message::query()
                ->where('channel_id', $this->activeChannelId)
                ->where('type', '!=', 'notification')
                ->select('id'))
            ->update(['read_at' => now()]);

        $this->dispatch('conversation-read');
    }

    /**
     * Resolve the active channel only when the caller may currently view it.
     * Returns null otherwise so callers fail closed without disclosure.
     */
    private function activeChannelIfViewable(): ?Channel
    {
        if ($this->activeChannelId === null) {
            return null;
        }

        $channel = Channel::find($this->activeChannelId);

        if ($channel === null || Auth::user()->cannot('view', $channel)) {
            return null;
        }

        return $channel;
    }

    /**
     * Fetch a message strictly within the active, viewable channel. Returns
     * null when the channel is inaccessible or the id is not part of it,
     * preventing cross-channel object access.
     */
    private function messageInActiveChannel(int $messageId): ?Message
    {
        $channel = $this->activeChannelIfViewable();
        if ($channel === null) {
            return null;
        }

        return Message::query()
            ->where('channel_id', $channel->id)
            ->whereKey($messageId)
            ->first();
    }

    public function render(MessageService $messageService, ContactMaskingService $masking)
    {
        $messages = [];
        $pinnedIds = [];
        $assignableMembers = [];
        $viewer = Auth::user();

        // Re-check view access on every render; a membership change between
        // requests must immediately stop plaintext from being produced.
        $channel = $this->activeChannelIfViewable();

        if ($channel !== null) {
            $starredIds = Star::query()->where('user_id', $viewer->id)->pluck('message_id')->all();
            $pinnedIds = Pin::query()->where('channel_id', $channel->id)->pluck('message_id')->all();

            // A channel-scoped admin (own-department Department Admin or Super
            // Admin) may resolve disputes from the thread.
            $canManageChannel = $viewer->can('administer', $channel);

            // Candidate assignees for promote-to-task: channel members other
            // than the requester.
            $assignableMembers = $channel->members()
                ->where('users.id', '!=', $viewer->id)
                ->orderBy('display_name')
                ->get(['users.id', 'display_name'])
                ->map(fn ($u) => ['id' => $u->id, 'name' => $u->display_name])
                ->all();

            $records = Message::query()
                ->where('channel_id', $channel->id)
                ->with(['sender:id,display_name,username,department_id', 'attachments', 'reads.user:id,display_name'])
                ->orderBy('sequence')
                ->limit(200)
                ->get();

            foreach ($records as $message) {
                $messages[] = $this->presentMessage($message, $messageService, $masking, $viewer, $pinnedIds, $starredIds, $canManageChannel);
            }

            // Interactive task actions belong on the most recent card per task
            // only; earlier cards are a historical trail. Compute the latest
            // task_card message id per task_id, then flag it.
            $latestCardByTask = [];
            foreach ($messages as $m) {
                if ($m['type'] === 'task_card' && ($m['task']['id'] ?? null) !== null) {
                    $latestCardByTask[$m['task']['id']] = $m['id'];
                }
            }
            foreach ($messages as $i => $m) {
                if ($m['type'] === 'task_card' && ($m['task']['id'] ?? null) !== null) {
                    $messages[$i]['task']['is_latest'] = $latestCardByTask[$m['task']['id']] === $m['id'];
                }
            }
        }

        return view('livewire.conversation-panel', [
            'messages' => $messages,
            'isDirect' => $channel?->isDirect() ?? false,
            'assignableMembers' => $assignableMembers,
        ]);
    }

    /**
     * Shape a message for the view. Privileged types (system, notification,
     * task_card) are rendered as structured cards from their `meta`, never as
     * decrypted text.
     *
     * @param  array<int, int>  $pinnedIds
     * @param  array<int, int>  $starredIds
     * @return array<string, mixed>
     */
    private function presentMessage(
        Message $message,
        MessageService $messageService,
        ContactMaskingService $masking,
        $viewer,
        array $pinnedIds,
        array $starredIds,
        bool $canManageChannel = false,
    ): array {
        $type = $message->type;
        $isCard = in_array($type, ['task_card', 'system', 'notification'], true);

        // For task cards, compute the viewer's permitted in-thread actions from
        // the task's current status and the viewer's role (assignee / requester
        // / channel-scoped admin), mirroring TaskService::assertActorMayTransition.
        $task = null;
        if ($type === 'task_card') {
            $task = $this->presentTaskCard($message->meta ?? [], $viewer, $canManageChannel);
        }

        $body = '';
        if (! $isCard) {
            $body = $messageService->decryptBody($message);

            if ($type === 'text' && ! $message->isDeleted()
                && $masking->shouldMask($viewer->department_id, $message->sender?->department_id)) {
                $body = $masking->mask($body);
            }
        }

        // Acknowledgment / delivery state for inline notification cards: who has
        // read (acknowledged) the message and whether the current viewer has.
        $acknowledgments = $message->reads
            ->filter(fn ($r) => $r->read_at !== null)
            ->map(fn ($r) => [
                'user' => $r->user?->display_name ?? 'Unknown',
                'at' => $r->read_at?->format('m/d/Y H:i'),
            ])->values()->all();

        $viewerAcknowledged = $message->reads
            ->firstWhere(fn ($r) => $r->user_id === $viewer->id)?->read_at !== null;

        return [
            'id' => $message->id,
            'body' => $body,
            'type' => $type,
            'is_card' => $isCard,
            'meta' => $message->meta ?? [],
            'deleted' => $message->isDeleted(),
            'edited' => $message->edited_at !== null,
            'risk_flagged' => $message->risk_flagged,
            'is_self' => $message->sender_id === $viewer->id,
            'editable' => $type === 'text' && $message->isEditable() && $message->sender_id === $viewer->id,
            'can_delete' => ! $isCard && ($message->sender_id === $viewer->id || $viewer->isAdmin()),
            'can_report' => ! $isCard && $message->sender_id !== $viewer->id && ! $message->isDeleted(),
            'can_promote' => ! $isCard && ! $message->isDeleted(),
            'task' => $task,
            'pinned' => in_array($message->id, $pinnedIds, true),
            'starred' => in_array($message->id, $starredIds, true),
            'sender' => $message->sender?->display_name ?? 'System',
            'at' => $message->created_at?->format('m/d/Y H:i'),
            'delivered_at' => $message->delivered_at?->format('m/d/Y H:i'),
            'acknowledgments' => $acknowledgments,
            'viewer_acknowledged' => $viewerAcknowledged,
            'attachments' => $message->attachments->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->original_name,
                'kind' => $a->kind,
            ])->all(),
        ];
    }

    /**
     * Shape a task card's interactive state: the update kind/note (for
     * milestone/progress/note cards) and the transition buttons the viewer is
     * permitted to use given the task's current status and their role.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function presentTaskCard(array $meta, $viewer, bool $canManageChannel): array
    {
        $status = (string) ($meta['status'] ?? 'requested');
        $statusEnum = TaskStatus::tryFrom($status);

        $isRequester = ($meta['requester_id'] ?? null) === $viewer->id;
        $isAssignee = ($meta['assignee_id'] ?? null) === $viewer->id;

        $labels = [
            'accepted' => 'Accept',
            'declined' => 'Decline',
            'in_progress' => 'Start work',
            'delivered' => 'Mark delivered',
            'confirmed' => 'Confirm delivery',
            'disputed' => 'Raise dispute',
            'resolved' => 'Resolve dispute',
        ];

        $actions = [];
        if ($statusEnum !== null) {
            foreach ($statusEnum->allowedNext() as $next) {
                $permitted = match ($next) {
                    TaskStatus::Accepted, TaskStatus::Declined,
                    TaskStatus::InProgress, TaskStatus::Delivered => $isAssignee,
                    TaskStatus::Confirmed => $isRequester,
                    TaskStatus::Disputed => $isRequester || $isAssignee,
                    TaskStatus::Resolved => $canManageChannel,
                    default => false,
                };
                if ($permitted) {
                    $actions[] = ['status' => $next->value, 'label' => $labels[$next->value] ?? ucfirst($next->value)];
                }
            }
        }

        return [
            'id' => $meta['task_id'] ?? null,
            'status' => $status,
            'event' => $meta['event'] ?? null,   // milestone | progress | note (update cards)
            'note' => $meta['note'] ?? null,
            'actions' => $actions,
            'can_update' => ($isRequester || $isAssignee)
                && $statusEnum !== null && ! $statusEnum->isTerminal(),
            'is_latest' => false,
        ];
    }
}
