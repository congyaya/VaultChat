<aside class="flex w-72 flex-col border-r border-slate-200 bg-white">
    <div class="border-b border-slate-100 px-4 py-3">
        <h2 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Conversations</h2>
    </div>

    <div class="vc-scroll flex-1 overflow-y-auto">
        @forelse ($channels as $channel)
            <button
                wire:key="channel-{{ $channel['id'] }}"
                wire:click="selectChannel({{ $channel['id'] }})"
                class="flex w-full items-center gap-3 border-b border-slate-50 px-4 py-3 text-left transition hover:bg-slate-50 {{ $activeChannelId === $channel['id'] ? 'bg-brand-50' : '' }}"
            >
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-sm font-semibold text-slate-600">
                    {{ strtoupper(substr($channel['name'], 0, 1)) }}
                </span>

                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2">
                        <span class="truncate text-sm font-medium text-slate-800">{{ $channel['name'] }}</span>
                        @if ($channel['presence'])
                            <span class="inline-block h-2 w-2 shrink-0 rounded-full
                                {{ $channel['presence'] === 'online' ? 'bg-green-500' : ($channel['presence'] === 'away' ? 'bg-amber-400' : 'bg-slate-300') }}"
                                title="{{ ucfirst($channel['presence']) }}"></span>
                        @endif
                    </span>
                    <span class="block text-xs capitalize text-slate-400">{{ $channel['type'] }}@if ($channel['muted']) &middot; muted @endif</span>
                </span>

                @if ($channel['unread'] > 0)
                    <span class="ml-auto inline-flex h-5 min-w-[1.25rem] items-center justify-center rounded-full bg-brand-600 px-1.5 text-xs font-semibold text-white">
                        {{ $channel['unread'] }}
                    </span>
                @endif
            </button>
        @empty
            <p class="px-4 py-6 text-sm text-slate-400">You are not a member of any conversation yet.</p>
        @endforelse
    </div>
</aside>
