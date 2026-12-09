<div class="relative" x-data @click.outside="$wire.open = false">
    <button
        wire:click="toggle"
        class="relative rounded-lg border border-slate-200 px-2.5 py-1.5 text-slate-500 hover:bg-slate-50"
        title="Notifications"
    >
        &#128276;
        @if ($unread > 0)
            <span class="absolute -right-1 -top-1 inline-flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-semibold text-white">
                {{ $unread }}
            </span>
        @endif
    </button>

    @if ($open)
        <div class="absolute right-0 z-20 mt-2 w-80 rounded-xl border border-slate-200 bg-white shadow-lg" x-cloak>
            <div class="border-b border-slate-100 px-4 py-2.5">
                <h3 class="text-sm font-semibold text-slate-800">Notifications</h3>
            </div>
            <div class="vc-scroll max-h-96 overflow-y-auto">
                @forelse ($items as $item)
                    <div wire:key="notif-{{ $item->id }}" class="flex items-start gap-2 border-b border-slate-50 px-4 py-3 {{ $item->read_at ? 'opacity-60' : '' }}">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-slate-800">{{ $item->title }}</p>
                            @if ($item->body)
                                <p class="text-xs text-slate-500">{{ $item->body }}</p>
                            @endif
                            <p class="mt-1 text-[11px] uppercase tracking-wide text-slate-300">{{ $item->category }} &middot; {{ $item->delivered_at?->format('m/d/Y H:i') }}</p>
                        </div>
                        @unless ($item->read_at)
                            <button wire:click="markRead({{ $item->id }})" class="text-xs text-brand-600 hover:underline">Mark read</button>
                        @endunless
                    </div>
                @empty
                    <p class="px-4 py-6 text-center text-sm text-slate-400">No notifications.</p>
                @endforelse
            </div>
        </div>
    @endif
</div>
