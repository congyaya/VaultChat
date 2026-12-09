<div class="flex min-h-0 flex-1 flex-col bg-slate-100">
    @if ($activeChannelId === null)
        <div class="flex flex-1 items-center justify-center">
            <div class="text-center">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-white text-slate-300 ring-1 ring-slate-200">&#9993;</div>
                <p class="text-sm text-slate-400">Select a conversation to start messaging.</p>
                @error('channel') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>
    @else
        <!-- Conversation header -->
        <div class="flex items-center justify-between border-b border-slate-200 bg-white px-5 py-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">{{ $channelName }}</h2>
                <p class="text-xs text-slate-400">End-to-end encrypted at rest &middot; on-premises</p>
            </div>
            <div class="flex items-center gap-3">
                @if ($flash)
                    <span class="text-xs text-green-600" wire:key="flash-{{ $flash }}">{{ $flash }}</span>
                @endif
                <button wire:click="toggleMute" class="text-xs text-slate-500 hover:text-brand-600">Mute / Unmute</button>
                @if ($isDirect)
                    <button wire:click="blockContact" wire:confirm="Block this contact?" class="text-xs text-slate-500 hover:text-red-600">Block</button>
                @endif
            </div>
        </div>

        @error('edit') <p class="bg-red-50 px-5 py-2 text-sm text-red-600">{{ $message }}</p> @enderror
        @error('report') <p class="bg-red-50 px-5 py-2 text-sm text-red-600">{{ $message }}</p> @enderror
        @error('task') <p class="bg-red-50 px-5 py-2 text-sm text-red-600">{{ $message }}</p> @enderror

        <!-- Message stream -->
        <div
            class="vc-scroll flex-1 space-y-3 overflow-y-auto px-5 py-4"
            x-data
            x-init="$nextTick(() => $el.scrollTop = $el.scrollHeight)"
            wire:key="stream-{{ $activeChannelId }}"
        >
            @forelse ($messages as $message)
                @if ($message['is_card'])
                    {{-- Structured in-thread cards: task_card / system / notification --}}
                    <div wire:key="card-{{ $message['id'] }}" class="flex justify-center">
                        @include('livewire.partials.message-card', ['card' => $message])
                    </div>
                @else
                    <div wire:key="msg-{{ $message['id'] }}" class="flex {{ $message['is_self'] ? 'justify-end' : 'justify-start' }}">
                        <div class="max-w-lg">
                            @if (! $message['is_self'])
                                <p class="mb-1 text-xs font-medium text-slate-500">{{ $message['sender'] }}</p>
                            @endif

                            <div class="rounded-2xl px-4 py-2 shadow-sm {{ $message['is_self'] ? 'vc-bubble-self' : 'vc-bubble-other' }}">
                                @if ($editingId === $message['id'])
                                    <div class="space-y-2">
                                        <textarea
                                            wire:model="editBody"
                                            rows="2"
                                            class="w-full rounded-lg border-slate-300 text-sm text-slate-800"
                                        ></textarea>
                                        <div class="flex gap-2">
                                            <button wire:click="saveEdit" class="rounded bg-white/90 px-2 py-1 text-xs font-medium text-brand-700">Save</button>
                                            <button wire:click="cancelEdit" class="rounded px-2 py-1 text-xs text-slate-200">Cancel</button>
                                        </div>
                                    </div>
                                @else
                                    @if ($message['deleted'])
                                        <p class="text-sm italic opacity-70">{{ $message['body'] }}</p>
                                    @else
                                        @if ($message['type'] === 'voice')
                                            <p class="mb-1 flex items-center gap-1 text-xs font-medium uppercase tracking-wide opacity-70">&#127908; Voice memo</p>
                                        @endif
                                        <p class="whitespace-pre-wrap break-words text-sm">@include('partials.message-body', ['body' => $message['body']])</p>

                                        @foreach ($message['attachments'] as $attachment)
                                            @if ($message['type'] === 'voice')
                                                <audio controls preload="none" class="mt-2 w-full" src="{{ route('api.attachments.show', $attachment['id']) }}"></audio>
                                            @else
                                                <a
                                                    href="{{ route('api.attachments.show', $attachment['id']) }}"
                                                    target="_blank"
                                                    class="mt-2 flex items-center gap-2 rounded-lg bg-black/5 px-2 py-1 text-xs underline"
                                                >
                                                    <span>&#128206;</span>{{ $attachment['name'] }} <span class="opacity-60">({{ $attachment['kind'] }})</span>
                                                </a>
                                            @endif
                                        @endforeach
                                    @endif
                                @endif
                            </div>

                            {{-- Inline promote-to-task composer --}}
                            @if ($promotingId === $message['id'])
                                <div class="mt-2 rounded-lg border border-brand-200 bg-brand-50 p-2 text-xs">
                                    <p class="mb-2 font-semibold uppercase tracking-wide text-brand-700">Promote to task</p>
                                    <input wire:model="taskTitle" type="text" placeholder="Task title" class="mb-2 block w-full rounded border-slate-300 text-xs" />
                                    <select wire:model="taskAssigneeId" class="mb-2 block w-full rounded border-slate-300 text-xs">
                                        <option value="">Select assignee…</option>
                                        @foreach ($assignableMembers as $member)
                                            <option value="{{ $member['id'] }}">{{ $member['name'] }}</option>
                                        @endforeach
                                    </select>
                                    <textarea wire:model="taskDescription" rows="2" placeholder="Description (optional)" class="mb-2 block w-full rounded border-slate-300 text-xs"></textarea>
                                    <div class="flex gap-2">
                                        <button wire:click="submitPromote" class="rounded bg-brand-600 px-2 py-1 font-medium text-white">Create task</button>
                                        <button wire:click="cancelPromote" class="rounded px-2 py-1 text-slate-500">Cancel</button>
                                    </div>
                                </div>
                            @endif

                            {{-- Inline report composer --}}
                            @if ($reportingId === $message['id'])
                                <div class="mt-2 rounded-lg border border-amber-200 bg-amber-50 p-2 text-xs">
                                    <select wire:model="reportCategory" class="mb-2 block w-full rounded border-slate-300 text-xs">
                                        <option value="harassment">Harassment</option>
                                        <option value="policy_violation">Policy violation</option>
                                    </select>
                                    <textarea wire:model="reportReason" rows="2" placeholder="Describe the issue (min 5 chars)" class="mb-2 block w-full rounded border-slate-300 text-xs"></textarea>
                                    <div class="flex gap-2">
                                        <button wire:click="submitReport" class="rounded bg-amber-600 px-2 py-1 font-medium text-white">Submit report</button>
                                        <button wire:click="cancelReport" class="rounded px-2 py-1 text-slate-500">Cancel</button>
                                    </div>
                                </div>
                            @endif

                            <div class="mt-1 flex flex-wrap items-center gap-2 text-[11px] text-slate-400 {{ $message['is_self'] ? 'justify-end' : '' }}">
                                <span>{{ $message['at'] }}</span>
                                @if ($message['edited'] && ! $message['deleted']) <span>&middot; edited</span> @endif
                                @if ($message['risk_flagged']) <span class="text-amber-500">&middot; flagged</span> @endif
                                @if ($message['pinned']) <span class="text-brand-500">&middot; pinned</span> @endif
                                @if ($message['starred']) <span class="text-yellow-500">&middot; &#9733; starred</span> @endif

                                @unless ($message['deleted'])
                                    <button wire:click="togglePin({{ $message['id'] }})" class="hover:text-brand-600">{{ $message['pinned'] ? 'Unpin' : 'Pin' }}</button>
                                    <button wire:click="toggleStar({{ $message['id'] }})" class="hover:text-yellow-600">{{ $message['starred'] ? 'Unstar' : 'Star' }}</button>
                                    @if ($message['editable'])
                                        <button wire:click="startEdit({{ $message['id'] }})" class="hover:text-brand-600">Edit</button>
                                    @endif
                                    @if ($message['can_delete'])
                                        <button wire:click="deleteMessage({{ $message['id'] }})" class="hover:text-red-600">Delete</button>
                                    @endif
                                    @if ($message['can_report'])
                                        <button wire:click="startReport({{ $message['id'] }})" class="hover:text-amber-600">Report</button>
                                    @endif
                                    @if ($message['can_promote'])
                                        <button wire:click="startPromote({{ $message['id'] }})" class="hover:text-brand-600">Promote to task</button>
                                    @endif
                                @endunless
                            </div>
                        </div>
                    </div>
                @endif
            @empty
                <p class="py-10 text-center text-sm text-slate-400">No messages yet. Say hello.</p>
            @endforelse
        </div>

        <!-- Composer -->
        <livewire:message-composer :channel-id="$activeChannelId" :key="'composer-'.$activeChannelId" />
    @endif
</div>
