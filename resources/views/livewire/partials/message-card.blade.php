{{--
    Structured in-thread card for privileged message types. $card is the shaped
    array from ConversationPanel::presentMessage (type, meta, timestamps, ack).
--}}
@php($meta = $card['meta'] ?? [])

@if ($card['type'] === 'task_card')
    @php($status = $meta['status'] ?? 'requested')
    @php($task = $card['task'] ?? [])
    @php($event = $task['event'] ?? null)
    <div class="w-full max-w-md rounded-xl border border-brand-200 bg-white p-3 shadow-sm">
        <div class="flex items-center justify-between">
            <span class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-brand-600">&#128203; Task</span>
            <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium capitalize text-brand-700">{{ str_replace('_', ' ', $status) }}</span>
        </div>
        <p class="mt-1 text-sm font-medium text-slate-800">{{ $meta['title'] ?? 'Task' }}</p>

        @if ($event)
            {{-- Milestone / progress / note update card --}}
            <p class="mt-1 text-xs font-semibold uppercase tracking-wide text-brand-500">{{ ucfirst($event) }}</p>
            <p class="mt-1 whitespace-pre-wrap break-words text-sm text-slate-600">{{ $task['note'] ?? '' }}</p>
        @else
            @php($cues = [
                'requested' => 'Promoted from a message and awaiting acceptance.',
                'accepted' => 'Accepted by the assignee.',
                'in_progress' => 'Work is in progress.',
                'delivered' => 'Marked delivered &mdash; awaiting confirmation.',
                'confirmed' => 'Delivery confirmed by the requester.',
                'disputed' => 'Disputed &mdash; flagged for administrator review.',
                'declined' => 'Declined by the assignee.',
                'resolved' => 'Dispute resolved by an administrator.',
            ])
            <p class="mt-1 text-xs text-slate-500">{!! $cues[$status] ?? 'Task updated.' !!}</p>
        @endif

        <p class="mt-2 text-[11px] text-slate-400">{{ $card['at'] }}</p>

        {{-- Interactive actions live on the most recent card for the task. --}}
        @if (! empty($task['is_latest']) && ! empty($task['id']))
            @if (! empty($task['actions']) || ! empty($task['can_update']))
                <div class="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-2">
                    @foreach ($task['actions'] as $action)
                        <button
                            wire:click="transitionTask({{ $task['id'] }}, '{{ $action['status'] }}')"
                            class="rounded-lg bg-brand-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-brand-700"
                        >{{ $action['label'] }}</button>
                    @endforeach
                    @if (! empty($task['can_update']))
                        <button
                            wire:click="startTaskUpdate({{ $task['id'] }})"
                            class="rounded-lg border border-brand-200 px-2.5 py-1 text-xs font-medium text-brand-700 hover:bg-brand-50"
                        >Add update</button>
                    @endif
                </div>
            @endif

            {{-- Inline milestone/progress/note composer --}}
            @if ($updatingTaskId === $task['id'])
                <div class="mt-2 rounded-lg border border-brand-200 bg-brand-50 p-2 text-xs">
                    <select wire:model="taskUpdateType" class="mb-2 block w-full rounded border-slate-300 text-xs">
                        <option value="progress">Progress</option>
                        <option value="milestone">Milestone</option>
                        <option value="note">Note</option>
                    </select>
                    <textarea wire:model="taskUpdateNote" rows="2" placeholder="Update details" class="mb-2 block w-full rounded border-slate-300 text-xs"></textarea>
                    <div class="flex gap-2">
                        <button wire:click="submitTaskUpdate" class="rounded bg-brand-600 px-2 py-1 font-medium text-white">Post update</button>
                        <button wire:click="cancelTaskUpdate" class="rounded px-2 py-1 text-slate-500">Cancel</button>
                    </div>
                </div>
            @endif
        @endif
    </div>

@elseif ($card['type'] === 'system')
    <div class="w-full max-w-md rounded-xl border border-amber-200 bg-amber-50 p-3 text-center shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">&#9888; System</p>
        @if (($meta['system'] ?? null) === 'task_disputed')
            <p class="mt-1 text-sm text-amber-800">A task was disputed and flagged for administrator review.</p>
        @else
            <p class="mt-1 text-sm text-amber-800">{{ $meta['title'] ?? 'System notice.' }}</p>
        @endif
        <p class="mt-2 text-[11px] text-amber-600/70">{{ $card['at'] }}</p>
    </div>

@elseif ($card['type'] === 'notification')
    {{-- Inline compliance / legal-hold notification with shared acknowledgment --}}
    <div class="w-full max-w-md rounded-xl border border-indigo-200 bg-indigo-50 p-3 shadow-sm">
        <p class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-indigo-700">
            &#128276; {{ str_replace('_', ' ', $meta['category'] ?? 'compliance') }}
        </p>
        <p class="mt-1 text-sm font-medium text-slate-800">{{ $meta['title'] ?? 'Compliance notification' }}</p>
        @if (! empty($meta['body']))
            <p class="mt-1 text-sm text-slate-600">{{ $meta['body'] }}</p>
        @endif

        <div class="mt-2 text-[11px] text-slate-500">
            <p>Delivered: {{ $card['delivered_at'] ?? $card['at'] }}</p>
            @forelse ($card['acknowledgments'] as $ack)
                <p class="text-green-600">&#10003; Acknowledged by {{ $ack['user'] }} &middot; {{ $ack['at'] }}</p>
            @empty
                <p class="text-slate-400">Awaiting acknowledgment from participants.</p>
            @endforelse
        </div>

        @unless ($card['viewer_acknowledged'])
            <button
                wire:click="acknowledgeNotification({{ $card['id'] }})"
                class="mt-2 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-700"
            >Acknowledge</button>
        @else
            <p class="mt-2 text-xs font-medium text-green-600">You acknowledged this notice.</p>
        @endunless
    </div>
@endif
