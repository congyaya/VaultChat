<?php

namespace App\Livewire;

use App\Enums\ReportStatus;
use App\Enums\RoleEnum;
use App\Models\Channel;
use App\Models\Department;
use App\Models\Report;
use App\Models\RetentionPolicy;
use App\Models\SensitiveWord;
use App\Models\User;
use App\Services\Admin\CsvImportService;
use App\Services\Admin\ExportService;
use App\Services\Auth\AccountService;
use App\Services\Compliance\ComplianceNotificationService;
use App\Services\Compliance\ReportService;
use App\Services\Compliance\RetentionService;
use App\Services\Compliance\RiskScanService;
use App\Services\Messaging\ChannelService;
use App\Support\DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

// Administration console: user management, CSV import, department/channel/member
// management, retention policy (org + per channel), sensitive-word dictionary,
// report triage, and legal-hold export. Visible only to admins (guarded by the
// route and re-checked here). Department Admins are scoped to their own
// department; Super Admins act organization-wide. All actions reuse the same
// services as the API so the authorization rules stay identical.
class AdminPanel extends Component
{
    use WithFileUploads;

    public string $tab = 'users';

    public string $flash = '';

    // New-user form.
    public string $newUsername = '';
    public string $newDisplayName = '';
    public string $newRole = 'member';
    public ?int $newDepartmentId = null;
    public string $newPassword = '';

    // CSV import.
    public $csvFile = null;
    /** @var array<string, mixed>|null */
    public ?array $importResult = null;

    // Department / channel / member management.
    public string $newDeptName = '';
    public string $newDeptDescription = '';
    public string $newChannelName = '';
    public ?int $newChannelDeptId = null;
    public ?int $memberChannelId = null;
    public ?int $memberUserId = null;
    public string $memberRole = 'member';

    // Retention form.
    public ?int $orgRetentionDays = null;

    // Sensitive-word form.
    public string $wordPattern = '';
    public string $wordCategory = 'general';
    public string $wordAction = 'flag';
    public bool $wordIsRegex = false;

    // Report triage form. The admin selects a report to act on, optionally
    // records investigation notes, and (when resolving) a resolution summary.
    // These mirror the fields the admin API exposes (ReportAdminController).
    public ?int $activeReportId = null;
    public string $reportNote = '';
    public string $reportResolution = '';

    // Legal-hold export form.
    public ?int $exportChannelId = null;
    public ?int $exportUserId = null;
    public string $exportKeyword = '';
    public string $exportDateFrom = '';
    public string $exportDateTo = '';
    /** @var array<string, mixed>|null */
    public ?array $exportResult = null;

    public function mount(): void
    {
        abort_unless(Auth::user()->isAdmin(), 403);
        $this->orgRetentionDays = RetentionPolicy::query()->where('scope', 'organization')->value('retention_days');
    }

    /**
     * Tabs whose data and controls are restricted to Super Admins. The blade
     * hides these for Department Admins, but the nav is cosmetic only — this
     * server-side guard is what actually prevents a Department Admin from
     * forcing the tab via a crafted Livewire call (issue #11).
     *
     * @var array<int, string>
     */
    private const SUPER_ADMIN_TABS = ['words'];

    public function setTab(string $tab): void
    {
        // Block Department Admins from selecting a Super-Admin-only tab even if
        // they forge the request; the hidden nav cannot be relied upon.
        if (in_array($tab, self::SUPER_ADMIN_TABS, true) && ! Auth::user()->isSuperAdmin()) {
            abort(403);
        }

        $this->tab = $tab;
        $this->flash = '';
    }

    // ---- Users -------------------------------------------------------------

    public function createUser(AccountService $accounts): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $data = $this->validate([
            'newUsername' => ['required', 'string', 'max:255', 'unique:users,username'],
            'newDisplayName' => ['required', 'string', 'max:255'],
            'newRole' => ['required', 'in:'.implode(',', RoleEnum::values())],
            'newDepartmentId' => ['nullable', 'integer', 'exists:departments,id'],
            'newPassword' => ['required', 'string', 'min:12', 'max:255'],
        ]);

        try {
            $accounts->create([
                'username' => $data['newUsername'],
                'display_name' => $data['newDisplayName'],
                'role' => $data['newRole'],
                'department_id' => $data['newDepartmentId'],
                'password' => $data['newPassword'],
            ], Auth::user());
        } catch (DomainException $e) {
            $this->addError('newPassword', $e->getMessage());

            return;
        }

        $this->reset(['newUsername', 'newDisplayName', 'newPassword']);
        $this->flash = 'User created.';
    }

    public function toggleUser(int $userId, AccountService $accounts): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $user = User::findOrFail($userId);
        if ($user->id === Auth::id()) {
            $this->addError('users', 'You cannot change your own account status.');

            return;
        }

        if ($user->isActive()) {
            $accounts->deactivate($user, Auth::user());
            $this->flash = "Deactivated {$user->username}.";
        } else {
            $accounts->reactivate($user, Auth::user());
            $this->flash = "Reactivated {$user->username}.";
        }
    }

    public function importCsv(CsvImportService $csv): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $this->validate([
            'csvFile' => ['required', 'file', 'max:10240'],
        ]);

        try {
            $this->importResult = $csv->import($this->csvFile->getRealPath());
            $this->flash = "CSV import processed: {$this->importResult['imported']} created, {$this->importResult['failed']} failed.";
        } catch (DomainException $e) {
            $this->addError('csvFile', $e->getMessage());
        }

        $this->reset('csvFile');
    }

    // ---- Departments / channels / members ----------------------------------

    public function createDepartment(): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $data = $this->validate([
            'newDeptName' => ['required', 'string', 'max:255', 'unique:departments,name'],
            'newDeptDescription' => ['nullable', 'string', 'max:1000'],
        ]);

        Department::create([
            'name' => $data['newDeptName'],
            'description' => $data['newDeptDescription'] ?: null,
            'created_by' => Auth::id(),
        ]);

        $this->reset(['newDeptName', 'newDeptDescription']);
        $this->flash = 'Department created.';
    }

    public function createChannel(ChannelService $channels): void
    {
        $actor = Auth::user();

        $data = $this->validate([
            'newChannelName' => ['required', 'string', 'max:255'],
            'newChannelDeptId' => ['required', 'integer', 'exists:departments,id'],
        ]);

        // Tenant isolation: a Department Admin may only create channels in their
        // own department; a Super Admin may target any department.
        if (! $actor->isSuperAdmin() && (int) $data['newChannelDeptId'] !== (int) $actor->department_id) {
            $this->addError('newChannelName', 'You can only create channels in your own department.');

            return;
        }

        $channel = Channel::create([
            'name' => $data['newChannelName'],
            'type' => 'department',
            'department_id' => $data['newChannelDeptId'],
            'created_by' => $actor->id,
        ]);
        $channels->addMember($channel, $actor, 'admin');

        $this->reset(['newChannelName']);
        $this->flash = 'Channel created.';
    }

    public function addMember(ChannelService $channels): void
    {
        $data = $this->validate([
            'memberChannelId' => ['required', 'integer', 'exists:channels,id'],
            'memberUserId' => ['required', 'integer', 'exists:users,id'],
            'memberRole' => ['required', 'in:member,admin'],
        ]);

        $channel = Channel::findOrFail($data['memberChannelId']);
        if (Auth::user()->cannot('administer', $channel)) {
            $this->addError('memberUserId', 'You cannot administer this channel.');

            return;
        }

        try {
            $channels->addMember($channel, User::findOrFail($data['memberUserId']), $data['memberRole']);
            $this->flash = 'Member added.';
        } catch (DomainException $e) {
            $this->addError('memberUserId', $e->getMessage());
        }
    }

    public function removeMember(int $channelId, int $userId, ChannelService $channels): void
    {
        $channel = Channel::findOrFail($channelId);
        if (Auth::user()->cannot('administer', $channel)) {
            $this->addError('memberUserId', 'You cannot administer this channel.');

            return;
        }

        $channels->removeMember($channel, User::findOrFail($userId));
        $this->flash = 'Member removed.';
    }

    // ---- Retention ---------------------------------------------------------

    public function saveOrgRetention(RetentionService $retention): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        try {
            $retention->setOrganizationDays($this->orgRetentionDays ?: null, Auth::id());
            $this->flash = 'Organization retention updated.';
        } catch (DomainException $e) {
            $this->addError('retention', $e->getMessage());
        }
    }

    public function setChannelRetention(int $channelId, ?int $days, RetentionService $retention): void
    {
        $channel = Channel::findOrFail($channelId);
        if (Auth::user()->cannot('administer', $channel)) {
            $this->addError('retention', 'You cannot administer this channel.');

            return;
        }

        try {
            $retention->setChannelRetention($channel, $days, $days === null, Auth::id());
            $this->flash = 'Channel retention updated.';
        } catch (DomainException $e) {
            $this->addError('retention', $e->getMessage());
        }
    }

    public function runPurge(RetentionService $retention): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $purged = $retention->purge(Auth::id());
        $this->flash = "Purge complete: {$purged} message(s) removed.";
    }

    // ---- Sensitive words ---------------------------------------------------

    public function addWord(RiskScanService $scanner, ComplianceNotificationService $compliance): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        $data = $this->validate([
            'wordPattern' => ['required', 'string', 'max:255'],
            'wordCategory' => ['required', 'string', 'max:64'],
            'wordAction' => ['required', 'in:flag,suppress'],
            'wordIsRegex' => ['boolean'],
        ]);

        SensitiveWord::create([
            'pattern' => $data['wordPattern'],
            'category' => $data['wordCategory'],
            'action' => $data['wordAction'],
            'is_regex' => $data['wordIsRegex'],
            'active' => true,
        ]);
        $scanner->flushCache();

        // Route the policy change to every active user's notification center.
        $compliance->announceOrganization(
            'policy',
            'Content policy updated',
            'A sensitive-word policy rule was added.',
            Auth::id(),
        );

        $this->reset(['wordPattern']);
        $this->flash = 'Sensitive word added.';
    }

    public function deleteWord(int $id, RiskScanService $scanner, ComplianceNotificationService $compliance): void
    {
        abort_unless(Auth::user()->isSuperAdmin(), 403);

        SensitiveWord::whereKey($id)->delete();
        $scanner->flushCache();

        $compliance->announceOrganization(
            'policy',
            'Content policy updated',
            'A sensitive-word policy rule was removed.',
            Auth::id(),
        );

        $this->flash = 'Sensitive word removed.';
    }

    // ---- Reports -----------------------------------------------------------

    /**
     * Open the triage form for a single report, resetting any prior input so
     * notes from one report never bleed into another.
     */
    public function selectReport(int $reportId): void
    {
        $report = Report::findOrFail($reportId);

        if (! $this->canActOnReport($report)) {
            $this->addError('reports', 'This report belongs to another department.');

            return;
        }

        $this->activeReportId = $report->id;
        $this->reportNote = '';
        $this->reportResolution = '';
        $this->resetErrorBag('reports');
    }

    public function cancelReport(): void
    {
        $this->activeReportId = null;
        $this->reportNote = '';
        $this->reportResolution = '';
    }

    public function transitionReport(int $reportId, string $status, ReportService $reports): void
    {
        $report = Report::findOrFail($reportId);

        if (! $this->canActOnReport($report)) {
            $this->addError('reports', 'This report belongs to another department.');

            return;
        }

        $next = ReportStatus::tryFrom($status);

        if ($next === null) {
            $this->addError('reports', 'Unknown report status.');

            return;
        }

        $data = $this->validate([
            'reportNote' => ['nullable', 'string', 'max:5000'],
            'reportResolution' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            // Pass the optional investigation note and resolution summary through
            // to the same service the admin API uses, so the Livewire console and
            // the API record identical triage trails (issue: Item 7).
            $reports->transition(
                $report,
                Auth::user(),
                $next,
                $data['reportNote'] !== '' ? $data['reportNote'] : null,
                $data['reportResolution'] !== '' ? $data['reportResolution'] : null,
            );
            $this->flash = "Report #{$report->id} moved to {$next->value}.";
            $this->cancelReport();
        } catch (DomainException $e) {
            $this->addError('reports', $e->getMessage());
        }
    }

    // ---- Legal-hold export --------------------------------------------------

    public function runExport(ExportService $exports): void
    {
        $data = $this->validate([
            'exportChannelId' => ['nullable', 'integer', 'exists:channels,id'],
            'exportUserId' => ['nullable', 'integer', 'exists:users,id'],
            'exportKeyword' => ['nullable', 'string', 'max:255'],
            'exportDateFrom' => ['nullable', 'string', 'max:32'],
            'exportDateTo' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $result = $exports->run(Auth::user(), [
                'channel_id' => $data['exportChannelId'],
                'user_id' => $data['exportUserId'],
                'keyword' => $data['exportKeyword'] ?: null,
                'date_from' => $data['exportDateFrom'] ?: null,
                'date_to' => $data['exportDateTo'] ?: null,
            ]);
        } catch (DomainException $e) {
            $this->addError('export', $e->getMessage());

            return;
        }

        $export = $result['export'];
        $this->exportResult = [
            'id' => $export->id,
            'message_count' => $export->message_count,
            'checksum' => $export->checksum_sha256,
            'file_path' => $export->file_path,
            'password' => $result['password'],
        ];
        $this->flash = "Export #{$export->id} created ({$export->message_count} messages).";
    }

    // ---- internals ---------------------------------------------------------

    private function canActOnReport(Report $report): bool
    {
        $actor = Auth::user();
        if ($actor->isSuperAdmin()) {
            return true;
        }

        $report->loadMissing('channel:id,department_id');

        return $report->channel !== null
            && $report->channel->department_id !== null
            && (int) $report->channel->department_id === (int) $actor->department_id;
    }

    public function render()
    {
        $actor = Auth::user();
        $isSuper = $actor->isSuperAdmin();

        // Tenant isolation: a Department Admin only sees their own department's
        // users, channels, departments, and reports.
        $users = User::with('department:id,name')
            ->when(! $isSuper, fn ($q) => $q->where('department_id', $actor->department_id))
            ->orderBy('display_name')->limit(500)->get();

        $departments = Department::query()
            ->when(! $isSuper, fn ($q) => $q->where('id', $actor->department_id))
            ->orderBy('name')->get(['id', 'name']);

        $channels = Channel::query()
            ->where('type', 'department')
            ->when(! $isSuper, fn ($q) => $q->where('department_id', $actor->department_id))
            ->with('members:id,display_name')
            ->orderBy('name')->get();

        $reports = Report::with(['reporter:id,display_name', 'channel:id,department_id'])
            ->when(! $isSuper, fn ($q) => $q->whereHas('channel', fn ($c) => $c->where('department_id', $actor->department_id)))
            ->latest()->limit(100)->get();

        return view('livewire.admin-panel', [
            'users' => $users,
            'departments' => $departments,
            'channels' => $channels,
            'allowedDays' => array_values((array) config('vaultchat.retention.allowed_days')),
            // The sensitive-word dictionary is Super-Admin-only data; never load
            // it for a Department Admin even if they force the 'words' tab.
            'words' => $isSuper
                ? SensitiveWord::orderBy('category')->orderBy('pattern')->get()
                : collect(),
            'reports' => $reports,
            'isSuper' => $isSuper,
        ]);
    }
}
