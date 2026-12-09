<div class="relative" x-data @click.outside="$wire.open = false">
    <button
        wire:click="toggle"
        class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-500 hover:bg-slate-50"
    >
        &#128269; Search
    </button>

    @if ($open)
        <div class="absolute right-0 z-20 mt-2 w-[28rem] rounded-xl border border-slate-200 bg-white p-4 shadow-lg" x-cloak>
            <div class="space-y-2">
                <input
                    type="text"
                    wire:model.live.debounce.400ms="keyword"
                    placeholder="Search messages&hellip;"
                    autofocus
                    class="block w-full rounded-lg border-slate-300 text-sm focus:border-brand-500 focus:ring-brand-500"
                >
                <div class="flex gap-2">
                    <select wire:model.live="senderId" class="block w-1/2 rounded-lg border-slate-300 text-xs">
                        <option value="">Any sender</option>
                        @foreach ($senders as $sender)
                            <option value="{{ $sender->id }}">{{ $sender->display_name }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="departmentId" class="block w-1/2 rounded-lg border-slate-300 text-xs">
                        <option value="">Any department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <input type="text" wire:model.live.debounce.400ms="dateFrom" placeholder="From MM/DD/YYYY" class="block w-1/2 rounded-lg border-slate-300 text-xs">
                    <input type="text" wire:model.live.debounce.400ms="dateTo" placeholder="To MM/DD/YYYY" class="block w-1/2 rounded-lg border-slate-300 text-xs">
                </div>
            </div>

            <div class="vc-scroll mt-3 max-h-80 overflow-y-auto">
                @forelse ($results as $result)
                    <button
                        wire:key="search-{{ $result['id'] }}"
                        wire:click="select({{ $result['channel_id'] }})"
                        class="block w-full rounded-lg px-2 py-2 text-left hover:bg-slate-50"
                    >
                        <p class="flex items-center justify-between text-xs text-slate-400">
                            <span class="font-medium text-slate-500">{{ $result['sender'] }} &middot; {{ $result['channel'] }}</span>
                            <span>{{ $result['at'] }}</span>
                        </p>
                        <p class="truncate text-sm text-slate-700">{{ $result['body'] }}</p>
                    </button>
                @empty
                    <p class="px-2 py-4 text-center text-sm text-slate-400">
                        @if (trim($keyword) === '') Type to search your conversations. @else No matches. @endif
                    </p>
                @endforelse
            </div>
        </div>
    @endif
</div>
