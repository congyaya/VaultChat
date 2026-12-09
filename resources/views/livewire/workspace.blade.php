<div class="flex h-full flex-col">
    <!-- Top bar -->
    <header class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3">
        <div class="flex items-center gap-3">
            <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-600 font-bold text-white">V</div>
            <div>
                <p class="text-sm font-semibold leading-tight text-slate-900">VaultChat</p>
                <p class="text-xs leading-tight text-slate-400">Compliance Messaging Hub</p>
            </div>

            <nav class="ml-6 flex items-center gap-1">
                <button
                    wire:click="setPanel('chat')"
                    class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $panel === 'chat' ? 'bg-brand-50 text-brand-700' : 'text-slate-500 hover:bg-slate-100' }}"
                >Conversations</button>
                @if ($user->isAdmin())
                    <button
                        wire:click="setPanel('admin')"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $panel === 'admin' ? 'bg-brand-50 text-brand-700' : 'text-slate-500 hover:bg-slate-100' }}"
                    >Administration</button>
                @endif
            </nav>
        </div>

        <div class="flex items-center gap-3">
            <livewire:search />
            <livewire:notification-center />

            <div class="flex items-center gap-2 border-l border-slate-200 pl-3">
                <div class="text-right">
                    <p class="text-sm font-medium leading-tight text-slate-800">{{ $user->display_name }}</p>
                    <p class="text-xs leading-tight text-slate-400">{{ \App\Enums\RoleEnum::from($user->role)->label() }}</p>
                </div>
                <button
                    wire:click="logout"
                    class="rounded-lg border border-slate-200 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100"
                >Sign out</button>
            </div>
        </div>
    </header>

    <!-- Body -->
    <div class="flex min-h-0 flex-1">
        @if ($panel === 'chat')
            <livewire:sidebar />
            <livewire:conversation-panel />
        @else
            <livewire:admin-panel />
        @endif
    </div>
</div>
