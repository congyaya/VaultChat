<?php

namespace Database\Seeders;

use App\Enums\RoleEnum;
use App\Models\Channel;
use App\Models\Department;
use App\Models\RetentionPolicy;
use App\Models\SensitiveWord;
use App\Models\Template;
use App\Models\User;
use App\Services\Auth\AccountService;
use App\Services\Messaging\ChannelService;
use App\Services\Messaging\MessageService;
use Illuminate\Database\Seeder;

// Seeds a realistic, English-only demo organization: a super admin, three
// regulated departments, members, sensitive-word dictionary, response
// templates, and seed conversations. All content is illustrative and local.
class DatabaseSeeder extends Seeder
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly ChannelService $channels,
        private readonly MessageService $messages,
    ) {}

    public function run(): void
    {
        $this->seedOrganizationRetention();
        $departments = $this->seedDepartments();
        $superAdmin = $this->seedSuperAdmin();
        $users = $this->seedMembers($departments, $superAdmin);
        $this->seedSensitiveWords();
        $this->seedTemplates($departments);
        $this->seedChannels($departments, $users, $superAdmin);
    }

    private function seedOrganizationRetention(): void
    {
        RetentionPolicy::query()->updateOrCreate(
            ['scope' => 'organization'],
            ['retention_days' => (int) config('vaultchat.retention.default_days')]
        );
    }

    /**
     * @return array<string, Department>
     */
    private function seedDepartments(): array
    {
        $names = [
            'healthcare' => 'Healthcare Operations',
            'legal' => 'Corporate Legal',
            'financial' => 'Financial Advisory',
        ];

        $departments = [];
        foreach ($names as $key => $name) {
            $departments[$key] = Department::query()->updateOrCreate(
                ['name' => $name],
                ['description' => "{$name} department workspace."]
            );
        }

        return $departments;
    }

    private function seedSuperAdmin(): User
    {
        if ($existing = User::query()->where('username', 'admin')->first()) {
            return $existing;
        }

        return $this->accounts->create([
            'username' => 'admin',
            'display_name' => 'System Administrator',
            'email' => 'admin@vaultchat.local',
            'role' => RoleEnum::SuperAdmin->value,
            'department_id' => null,
            'password' => 'ChangeMe!Admin2026',
        ]);
    }

    /**
     * @param  array<string, Department>  $departments
     * @return array<string, User>
     */
    private function seedMembers(array $departments, User $superAdmin): array
    {
        $seed = [
            // username, display name, role, department key
            ['dr.reed', 'Dr. Alice Reed', RoleEnum::DepartmentAdmin->value, 'healthcare'],
            ['nurse.bell', 'Nathan Bell', RoleEnum::Member->value, 'healthcare'],
            ['counsel.kim', 'Karen Kim', RoleEnum::DepartmentAdmin->value, 'legal'],
            ['paralegal.ortiz', 'Pedro Ortiz', RoleEnum::Member->value, 'legal'],
            ['advisor.shah', 'Sara Shah', RoleEnum::DepartmentAdmin->value, 'financial'],
            ['analyst.wong', 'Will Wong', RoleEnum::Member->value, 'financial'],
        ];

        $users = ['admin' => $superAdmin];
        foreach ($seed as [$username, $display, $role, $deptKey]) {
            if ($existing = User::query()->where('username', $username)->first()) {
                $users[$username] = $existing;

                continue;
            }

            $users[$username] = $this->accounts->create([
                'username' => $username,
                'display_name' => $display,
                'email' => $username.'@vaultchat.local',
                'role' => $role,
                'department_id' => $departments[$deptKey]->id,
                'password' => 'Welcome!VaultChat1',
            ]);
        }

        return $users;
    }

    private function seedSensitiveWords(): void
    {
        $words = [
            ['wire transfer', 'wire_transfer', 'flag', false],
            ['routing number', 'wire_transfer', 'flag', false],
            ['send me your password', 'credential_request', 'suppress', false],
            ['social security number', 'credential_request', 'flag', false],
            ['/\bssn\b/', 'credential_request', 'flag', true],
            ['text me on whatsapp', 'off_platform', 'flag', false],
            ['insider tip', 'social_engineering', 'suppress', false],
        ];

        foreach ($words as [$pattern, $category, $action, $isRegex]) {
            SensitiveWord::query()->updateOrCreate(
                ['pattern' => $pattern],
                ['category' => $category, 'action' => $action, 'is_regex' => $isRegex, 'active' => true]
            );
        }
    }

    /**
     * @param  array<string, Department>  $departments
     */
    private function seedTemplates(array $departments): void
    {
        $templates = [
            [null, 'Compliance reminder', 'Please remember that this conversation is recorded and retained for compliance purposes.'],
            [$departments['healthcare']->id, 'PHI handling', 'Do not share protected health information outside the approved care team.'],
            [$departments['legal']->id, 'Privilege notice', 'This communication may be privileged and confidential. Handle accordingly.'],
            [$departments['financial']->id, 'Suitability check', 'Confirm the client suitability assessment is on file before advising.'],
        ];

        foreach ($templates as [$deptId, $title, $body]) {
            Template::query()->updateOrCreate(
                ['title' => $title],
                ['department_id' => $deptId, 'body' => $body]
            );
        }
    }

    /**
     * @param  array<string, Department>  $departments
     * @param  array<string, User>  $users
     */
    private function seedChannels(array $departments, array $users, User $superAdmin): void
    {
        // One department channel per department with its members.
        $map = [
            'healthcare' => ['dr.reed', 'nurse.bell'],
            'legal' => ['counsel.kim', 'paralegal.ortiz'],
            'financial' => ['advisor.shah', 'analyst.wong'],
        ];

        foreach ($map as $deptKey => $memberUsernames) {
            $channel = Channel::query()->firstOrCreate(
                ['name' => $departments[$deptKey]->name.' Team', 'type' => 'department'],
                ['department_id' => $departments[$deptKey]->id, 'created_by' => $superAdmin->id]
            );

            foreach ($memberUsernames as $i => $username) {
                $this->channels->addMember($channel, $users[$username], $i === 0 ? 'admin' : 'member');
            }

            // A couple of seed messages so the workspace is not empty.
            $first = $users[$memberUsernames[0]];
            $second = $users[$memberUsernames[1]];

            if ($channel->messages()->count() === 0) {
                $this->messages->send($first, $channel, 'Welcome to the '.$departments[$deptKey]->name.' channel.', ['dedup_key' => "seed-{$channel->id}-1"]);
                $this->messages->send($second, $channel, 'Thanks. Reminder: all messages here are retained for compliance.', ['dedup_key' => "seed-{$channel->id}-2"]);
            }
        }

        // A direct conversation between two department admins across departments.
        $direct = Channel::query()->firstOrCreate(
            ['name' => 'Direct: Reed & Kim', 'type' => 'direct'],
            ['created_by' => $superAdmin->id]
        );
        $this->channels->addMember($direct, $users['dr.reed']);
        $this->channels->addMember($direct, $users['counsel.kim']);

        if ($direct->messages()->count() === 0) {
            $this->messages->send($users['dr.reed'], $direct, 'Can you review the updated patient consent policy? My email is reed@hospital.example and my desk line is 555-0142.', ['dedup_key' => "seed-{$direct->id}-1"]);
        }
    }
}
