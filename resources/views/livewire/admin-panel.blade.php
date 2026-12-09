<div class="flex min-h-0 flex-1 flex-col bg-slate-100">
    <!-- Admin tabs -->
    <div class="flex flex-wrap items-center gap-1 border-b border-slate-200 bg-white px-5 py-2">
        @php($tabs = ['users' => 'Users', 'channels' => 'Channels', 'retention' => 'Retention', 'words' => 'Sensitive Words', 'reports' => 'Reports', 'export' => 'Legal Hold'])
        @if (! $isSuper)
            {{-- Department Admins do not manage the org-wide sensitive-word dictionary. --}}
            @php($tabs = \Illuminate\Support\Arr::except($tabs, ['words']))
        @endif
        @foreach ($tabs as $key => $label)
            <button
                wire:click="setTab('{{ $key }}')"
                class="rounded-lg px-3 py-1.5 text-sm font-medium {{ $tab === $key ? 'bg-brand-50 text-brand-700' : 'text-slate-500 hover:bg-slate-100' }}"
            >{{ $label }}</button>
        @endforeach

        @if ($flash)
            <span class="ml-auto text-sm text-green-600">{{ $flash }}</span>
        @endif
    </div>

    <div class="vc-scroll flex-1 overflow-y-auto p-6">
        {{-- USERS --}}
        @if ($tab === 'users')
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-400">
                                <tr>
                                    <th class="px-4 py-2">User</th><th class="px-4 py-2">Role</th>
                                    <th class="px-4 py-2">Department</th><th class="px-4 py-2">Status</th><th class="px-4 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                @foreach ($users as $u)
                                    <tr wire:key="user-{{ $u->id }}">
                                        <td class="px-4 py-2">
                                            <p class="font-medium text-slate-800">{{ $u->display_name }}</p>
                                            <p class="text-xs text-slate-400">{{ $u->username }}</p>
                                        </td>
                                        <td class="px-4 py-2 text-slate-600">{{ \App\Enums\RoleEnum::from($u->role)->label() }}</td>
                                        <td class="px-4 py-2 text-slate-600">{{ $u->department?->name ?? '&mdash;' }}</td>
                                        <td class="px-4 py-2">
                                            <span class="rounded-full px-2 py-0.5 text-xs {{ $u->status === 'active' ? 'bg-green-100 text-green-700' : 'bg-slate-200 text-slate-600' }}">{{ $u->status }}</span>
                                        </td>
                                        <td class="px-4 py-2 text-right">
                                            @if (auth()->user()->isSuperAdmin() && $u->id !== auth()->id())
                                                <button wire:click="toggleUser({{ $u->id }})" class="text-xs text-brand-600 hover:underline">
                                                    {{ $u->status === 'active' ? 'Deactivate' : 'Reactivate' }}
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @error('users') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                @if (auth()->user()->isSuperAdmin())
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-3 text-sm font-semibold text-slate-800">Create user</h3>
                        <form wire:submit="createUser" class="space-y-3">
                            <input type="text" wire:model="newUsername" placeholder="Username" class="block w-full rounded-lg border-slate-300 text-sm">
                            @error('newUsername') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <input type="text" wire:model="newDisplayName" placeholder="Display name" class="block w-full rounded-lg border-slate-300 text-sm">
                            @error('newDisplayName') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <select wire:model="newRole" class="block w-full rounded-lg border-slate-300 text-sm">
                                <option value="member">Member</option>
                                <option value="department_admin">Department Admin</option>
                                <option value="super_admin">Super Admin</option>
                            </select>
                            <select wire:model="newDepartmentId" class="block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">No department</option>
                                @foreach ($departments as $d)
                                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" wire:model="newPassword" placeholder="Initial password (min 12 chars)" class="block w-full rounded-lg border-slate-300 text-sm">
                            @error('newPassword') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <button type="submit" class="w-full rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">Create user</button>
                        </form>

                        <div class="mt-6 border-t border-slate-100 pt-4">
                            <h3 class="mb-1 text-sm font-semibold text-slate-800">Bulk import (CSV)</h3>
                            <p class="mb-3 text-xs text-slate-400">Columns: username, display_name, department, role. Up to {{ config('vaultchat.limits.csv_import_rows') }} rows.</p>
                            <form wire:submit="importCsv" class="space-y-3">
                                <input type="file" wire:model="csvFile" accept=".csv,text/csv" class="block w-full text-sm text-slate-600">
                                @error('csvFile') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                                <button type="submit" wire:loading.attr="disabled" wire:target="importCsv,csvFile" class="w-full rounded-lg border border-brand-200 bg-brand-50 px-3 py-2 text-sm font-medium text-brand-700 hover:bg-brand-100">
                                    <span wire:loading.remove wire:target="importCsv">Import users</span>
                                    <span wire:loading wire:target="importCsv,csvFile">Processing&hellip;</span>
                                </button>
                            </form>
                            @if ($importResult !== null)
                                <div class="mt-3 rounded-lg bg-slate-50 p-3 text-xs">
                                    <p class="font-medium text-slate-700">{{ $importResult['imported'] }} imported, {{ $importResult['failed'] }} failed (of {{ $importResult['total'] }}).</p>
                                    @if (! empty($importResult['errors']))
                                        <ul class="mt-1 list-inside list-disc text-red-600">
                                            @foreach (array_slice($importResult['errors'], 0, 10) as $err)
                                                <li>Row {{ $err['row'] ?? '?' }}: {{ $err['error'] ?? json_encode($err) }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @endif

        {{-- CHANNELS / DEPARTMENTS / MEMBERS --}}
        @if ($tab === 'channels')
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="lg:col-span-2 space-y-4">
                    @error('memberUserId') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    @forelse ($channels as $c)
                        <div wire:key="chan-{{ $c->id }}" class="rounded-xl border border-slate-200 bg-white p-4">
                            <div class="flex items-center justify-between">
                                <h3 class="text-sm font-semibold text-slate-800">{{ $c->name }}</h3>
                                <span class="text-xs text-slate-400">{{ $c->members->count() }} member(s)</span>
                            </div>
                            <ul class="mt-2 divide-y divide-slate-50 text-sm">
                                @foreach ($c->members as $m)
                                    <li wire:key="cm-{{ $c->id }}-{{ $m->id }}" class="flex items-center justify-between py-1.5">
                                        <span class="text-slate-700">{{ $m->display_name }}</span>
                                        <button wire:click="removeMember({{ $c->id }}, {{ $m->id }})" class="text-xs text-red-600 hover:underline">Remove</button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <p class="rounded-xl border border-slate-200 bg-white p-6 text-center text-sm text-slate-400">No department channels yet.</p>
                    @endforelse
                </div>

                <div class="space-y-6">
                    @if ($isSuper)
                        <div class="rounded-xl border border-slate-200 bg-white p-4">
                            <h3 class="mb-3 text-sm font-semibold text-slate-800">Create department</h3>
                            <form wire:submit="createDepartment" class="space-y-3">
                                <input type="text" wire:model="newDeptName" placeholder="Department name" class="block w-full rounded-lg border-slate-300 text-sm">
                                @error('newDeptName') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                                <input type="text" wire:model="newDeptDescription" placeholder="Description (optional)" class="block w-full rounded-lg border-slate-300 text-sm">
                                <button type="submit" class="w-full rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">Create department</button>
                            </form>
                        </div>
                    @endif

                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-3 text-sm font-semibold text-slate-800">Create channel</h3>
                        <form wire:submit="createChannel" class="space-y-3">
                            <input type="text" wire:model="newChannelName" placeholder="Channel name" class="block w-full rounded-lg border-slate-300 text-sm">
                            @error('newChannelName') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                            <select wire:model="newChannelDeptId" class="block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select department</option>
                                @foreach ($departments as $d)
                                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="w-full rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">Create channel</button>
                        </form>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-3 text-sm font-semibold text-slate-800">Add member to channel</h3>
                        <form wire:submit="addMember" class="space-y-3">
                            <select wire:model="memberChannelId" class="block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select channel</option>
                                @foreach ($channels as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                            <select wire:model="memberUserId" class="block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select user</option>
                                @foreach ($users as $u)
                                    <option value="{{ $u->id }}">{{ $u->display_name }}</option>
                                @endforeach
                            </select>
                            <select wire:model="memberRole" class="block w-full rounded-lg border-slate-300 text-sm">
                                <option value="member">Member</option>
                                <option value="admin">Channel admin</option>
                            </select>
                            <button type="submit" class="w-full rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">Add member</button>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        {{-- RETENTION --}}
        @if ($tab === 'retention')
            <div class="max-w-2xl space-y-6">
                {{-- Organization-wide retention and the global purge are Super-Admin-only.
                     Department Admins only manage their own channels' windows below. --}}
                @if ($isSuper)
                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-3 text-sm font-semibold text-slate-800">Organization-wide retention</h3>
                        <form wire:submit="saveOrgRetention" class="flex items-center gap-3">
                            <select wire:model="orgRetentionDays" class="rounded-lg border-slate-300 text-sm">
                                <option value="">Indefinite</option>
                                @foreach ($allowedDays as $days)
                                    <option value="{{ $days }}">{{ $days }} days</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">Save</button>
                        </form>
                        @error('retention') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-white p-4">
                        <h3 class="mb-1 text-sm font-semibold text-slate-800">Run retention purge now</h3>
                        <p class="mb-3 text-xs text-slate-400">Deletes messages older than each channel's effective retention window.</p>
                        <button wire:click="runPurge" wire:confirm="Permanently purge expired messages now?" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-100">
                            Purge expired messages
                        </button>
                    </div>
                @endif

                <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <h3 class="border-b border-slate-100 px-4 py-2 text-sm font-semibold text-slate-800">Per-channel windows</h3>
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <tbody class="divide-y divide-slate-50">
                            @forelse ($channels as $c)
                                <tr wire:key="chan-ret-{{ $c->id }}">
                                    <td class="px-4 py-2 text-slate-700">{{ $c->name }}</td>
                                    <td class="px-4 py-2 text-right text-slate-500">
                                        {{ $c->retention_indefinite ? 'Indefinite' : ($c->retention_days ? $c->retention_days.' days' : 'Org default') }}
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        <div class="inline-flex items-center gap-1">
                                            @foreach ($allowedDays as $days)
                                                <button wire:click="setChannelRetention({{ $c->id }}, {{ $days }})" class="rounded border border-slate-200 px-1.5 py-0.5 text-xs text-slate-500 hover:bg-slate-50">{{ $days }}d</button>
                                            @endforeach
                                            <button wire:click="setChannelRetention({{ $c->id }}, null)" class="rounded border border-slate-200 px-1.5 py-0.5 text-xs text-slate-500 hover:bg-slate-50">&infin;</button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-6 text-center text-slate-400">No channels.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    @unless ($isSuper)
                        @error('retention') <p class="px-4 py-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    @endunless
                </div>
            </div>
        @endif

        {{-- SENSITIVE WORDS --}}
        @if ($tab === 'words')
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div class="lg:col-span-2 overflow-hidden rounded-xl border border-slate-200 bg-white">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-400">
                            <tr><th class="px-4 py-2">Pattern</th><th class="px-4 py-2">Category</th><th class="px-4 py-2">Action</th><th class="px-4 py-2">Type</th><th class="px-4 py-2"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @forelse ($words as $w)
                                <tr wire:key="word-{{ $w->id }}">
                                    <td class="px-4 py-2 font-mono text-slate-700">{{ $w->pattern }}</td>
                                    <td class="px-4 py-2 text-slate-600">{{ $w->category }}</td>
                                    <td class="px-4 py-2">
                                        <span class="rounded-full px-2 py-0.5 text-xs {{ $w->action === 'suppress' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ $w->action }}</span>
                                    </td>
                                    <td class="px-4 py-2 text-xs text-slate-400">{{ $w->is_regex ? 'regex' : 'literal' }}</td>
                                    <td class="px-4 py-2 text-right"><button wire:click="deleteWord({{ $w->id }})" class="text-xs text-red-600 hover:underline">Remove</button></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No sensitive words configured.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <h3 class="mb-3 text-sm font-semibold text-slate-800">Add sensitive word</h3>
                    <form wire:submit="addWord" class="space-y-3">
                        <input type="text" wire:model="wordPattern" placeholder="Pattern or phrase" class="block w-full rounded-lg border-slate-300 text-sm">
                        @error('wordPattern') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        <input type="text" wire:model="wordCategory" placeholder="Category" class="block w-full rounded-lg border-slate-300 text-sm">
                        <select wire:model="wordAction" class="block w-full rounded-lg border-slate-300 text-sm">
                            <option value="flag">Flag (record only)</option>
                            <option value="suppress">Suppress (block send)</option>
                        </select>
                        <label class="flex items-center gap-2 text-sm text-slate-600">
                            <input type="checkbox" wire:model="wordIsRegex" class="rounded border-slate-300"> Treat as regular expression
                        </label>
                        <button type="submit" class="w-full rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">Add word</button>
                    </form>
                </div>
            </div>
        @endif

        {{-- REPORTS --}}
        @if ($tab === 'reports')
            <div class="max-w-4xl overflow-hidden rounded-xl border border-slate-200 bg-white">
                @error('reports') <p class="px-4 py-2 text-sm text-red-600">{{ $message }}</p> @enderror
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-400">
                        <tr><th class="px-4 py-2">#</th><th class="px-4 py-2">Category</th><th class="px-4 py-2">Reporter</th><th class="px-4 py-2">Status</th><th class="px-4 py-2">Actions</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @forelse ($reports as $r)
                            <tr wire:key="report-{{ $r->id }}">
                                <td class="px-4 py-2 text-slate-500">{{ $r->id }}</td>
                                <td class="px-4 py-2 text-slate-700">{{ $r->category }}</td>
                                <td class="px-4 py-2 text-slate-600">{{ $r->reporter?->display_name }}</td>
                                <td class="px-4 py-2"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs capitalize text-slate-600">{{ $r->status }}</span></td>
                                <td class="px-4 py-2">
                                    <button wire:click="selectReport({{ $r->id }})" class="text-xs text-brand-600 hover:underline">Triage</button>
                                </td>
                            </tr>
                            @if ($activeReportId === $r->id)
                                <tr wire:key="report-triage-{{ $r->id }}" class="bg-slate-50">
                                    <td colspan="5" class="px-4 py-3">
                                        <div class="space-y-3">
                                            <p class="text-xs text-slate-500">{{ $r->description }}</p>

                                            @if ($r->investigation_notes)
                                                <div class="rounded-lg border border-slate-200 bg-white p-2">
                                                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">Investigation notes</p>
                                                    <p class="whitespace-pre-line text-xs text-slate-600">{{ $r->investigation_notes }}</p>
                                                </div>
                                            @endif
                                            @if ($r->resolution)
                                                <div class="rounded-lg border border-slate-200 bg-white p-2">
                                                    <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">Resolution</p>
                                                    <p class="whitespace-pre-line text-xs text-slate-600">{{ $r->resolution }}</p>
                                                </div>
                                            @endif

                                            <div>
                                                <label class="mb-1 block text-xs font-medium text-slate-500">Add investigation note</label>
                                                <textarea wire:model="reportNote" rows="2" placeholder="Optional note appended to the investigation trail&hellip;" class="block w-full rounded-lg border-slate-300 text-sm"></textarea>
                                                @error('reportNote') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                            </div>
                                            <div>
                                                <label class="mb-1 block text-xs font-medium text-slate-500">Resolution summary</label>
                                                <textarea wire:model="reportResolution" rows="2" placeholder="Recorded when resolving the report&hellip;" class="block w-full rounded-lg border-slate-300 text-sm"></textarea>
                                                @error('reportResolution') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2">
                                                @foreach (\App\Enums\ReportStatus::from($r->status)->allowedNext() as $next)
                                                    <button wire:click="transitionReport({{ $r->id }}, '{{ $next->value }}')" class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-brand-700">&rarr; {{ ucfirst($next->value) }}</button>
                                                @endforeach
                                                <button wire:click="cancelReport" class="text-xs text-slate-500 hover:underline">Cancel</button>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">No reports filed.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        {{-- LEGAL HOLD EXPORT --}}
        @if ($tab === 'export')
            <div class="max-w-2xl space-y-6">
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <h3 class="mb-1 text-sm font-semibold text-slate-800">Create legal-hold export</h3>
                    <p class="mb-3 text-xs text-slate-400">
                        Produces an encrypted ZIP archive of matching messages with a SHA-256 checksum.
                        Up to {{ number_format((int) config('vaultchat.limits.export_messages')) }} messages per export.
                    </p>
                    <form wire:submit="runExport" class="space-y-3">
                        <select wire:model="exportChannelId" class="block w-full rounded-lg border-slate-300 text-sm">
                            <option value="">All accessible channels</option>
                            @foreach ($channels as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                        <select wire:model="exportUserId" class="block w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Any sender</option>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}">{{ $u->display_name }}</option>
                            @endforeach
                        </select>
                        <input type="text" wire:model="exportKeyword" placeholder="Keyword (optional)" class="block w-full rounded-lg border-slate-300 text-sm">
                        <div class="flex gap-3">
                            <label class="flex-1 text-xs text-slate-500">From
                                <input type="date" wire:model="exportDateFrom" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <label class="flex-1 text-xs text-slate-500">To
                                <input type="date" wire:model="exportDateTo" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            </label>
                        </div>
                        @error('export') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
                        <button type="submit" wire:loading.attr="disabled" wire:target="runExport" class="rounded-lg bg-brand-600 px-3 py-2 text-sm font-medium text-white hover:bg-brand-700">
                            <span wire:loading.remove wire:target="runExport">Generate export</span>
                            <span wire:loading wire:target="runExport">Generating&hellip;</span>
                        </button>
                    </form>
                </div>

                @if ($exportResult !== null)
                    <div class="rounded-xl border border-green-200 bg-green-50 p-4 text-sm">
                        <h3 class="mb-2 font-semibold text-green-800">Export #{{ $exportResult['id'] }} ready</h3>
                        <dl class="space-y-1 text-xs text-slate-600">
                            <div class="flex justify-between"><dt>Messages</dt><dd class="font-medium">{{ $exportResult['message_count'] }}</dd></div>
                            <div class="flex justify-between"><dt>Archive password</dt><dd class="font-mono">{{ $exportResult['password'] }}</dd></div>
                            <div><dt>SHA-256</dt><dd class="mt-0.5 break-all font-mono text-[11px]">{{ $exportResult['checksum'] }}</dd></div>
                        </dl>
                        <p class="mt-2 text-[11px] text-slate-500">Store the password securely &mdash; it is shown only once.</p>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>
