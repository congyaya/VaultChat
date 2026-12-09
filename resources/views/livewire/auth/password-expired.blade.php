<div class="flex min-h-full items-center justify-center px-4 py-12">
    <div class="w-full max-w-md">
        <div class="mb-8 text-center">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-600 text-2xl font-bold text-white">
                V
            </div>
            <h1 class="text-2xl font-semibold text-slate-900">Password expired</h1>
            <p class="mt-1 text-sm text-slate-500">Choose a new password to continue</p>
        </div>

        <form wire:submit="updatePassword" class="space-y-5 rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700 ring-1 ring-amber-200">
                Your password has expired. For security, please set a new password before accessing your workspace.
            </p>

            <div>
                <label for="current_password" class="block text-sm font-medium text-slate-700">Current password</label>
                <input
                    id="current_password"
                    type="password"
                    wire:model="current_password"
                    autocomplete="current-password"
                    autofocus
                    class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                >
                @error('current_password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="new_password" class="block text-sm font-medium text-slate-700">New password</label>
                <input
                    id="new_password"
                    type="password"
                    wire:model="new_password"
                    autocomplete="new-password"
                    class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                >
                @error('new_password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="new_password_confirmation" class="block text-sm font-medium text-slate-700">Confirm new password</label>
                <input
                    id="new_password_confirmation"
                    type="password"
                    wire:model="new_password_confirmation"
                    autocomplete="new-password"
                    class="mt-1 block w-full rounded-lg border-slate-300 shadow-sm focus:border-brand-500 focus:ring-brand-500"
                >
            </div>

            <button
                type="submit"
                class="flex w-full items-center justify-center rounded-lg bg-brand-600 px-4 py-2.5 font-medium text-white transition hover:bg-brand-700 focus:outline-none focus:ring-2 focus:ring-brand-500 focus:ring-offset-2"
                wire:loading.attr="disabled"
            >
                <span wire:loading.remove wire:target="updatePassword">Update password</span>
                <span wire:loading wire:target="updatePassword">Updating&hellip;</span>
            </button>
        </form>
    </div>
</div>
