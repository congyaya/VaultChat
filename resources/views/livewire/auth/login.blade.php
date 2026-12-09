<div class="flex min-h-full items-center justify-center px-4 py-12">
    <div class="w-full max-w-md">
        <div class="mb-8 text-center">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-600 text-2xl font-bold text-white">
                V
            </div>
            <h1 class="text-2xl font-semibold text-slate-900">VaultChat</h1>
            <p class="mt-1 text-sm text-slate-500">Compliance Messaging Hub</p>
        </div>

        <form wire:submit="authenticate" class="space-y-5 rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
            <div>
                <label for="username" class="block text-sm font-medium text-slate-700">Username</label>
                <input
                    id="username"
                    type="text"
                    wire:model="username"
                    autocomplete="username"
                    autofocus
                    class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                >
                @error('username') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                <input
                    id="password"
                    type="password"
                    wire:model="password"
                    autocomplete="current-password"
                    class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                >
                @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <button
                type="submit"
                class="flex w-full items-center justify-center rounded-lg bg-brand-600 px-4 py-2.5 font-medium text-white transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove wire:target="authenticate">Sign in</span>
                <span wire:loading wire:target="authenticate">Signing in&hellip;</span>
            </button>

            <p class="text-center text-xs text-slate-400">
                Self-hosted &middot; All conversations stay on-premises
            </p>
        </form>
    </div>
</div>
