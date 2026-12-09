<?php

namespace App\Services\Auth;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;

// Account lifecycle: creation, deactivation (immediate session invalidation),
// reactivation. Deactivated users' messages are retained per retention policy.
class AccountService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly AuthenticationService $auth,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?User $actor = null): User
    {
        if (! in_array($data['role'], RoleEnum::values(), true)) {
            throw DomainException::unprocessable('Invalid role.');
        }

        $user = new User([
            'username' => $data['username'],
            'display_name' => $data['display_name'],
            'email' => $data['email'] ?? null,
            'role' => $data['role'],
            'department_id' => $data['department_id'] ?? null,
            'status' => 'active',
        ]);
        // Persist without a usable password first, then apply policy-checked one.
        $user->password = bcrypt(bin2hex(random_bytes(8)));
        $user->save();

        $this->auth->setPassword($user, $data['password']);

        $this->audit->record('account_created', $actor?->id, User::class, $user->id, [
            'username' => $user->username,
            'role' => $user->role,
        ]);

        return $user->refresh();
    }

    /**
     * Deactivate an account: invalidate all sessions/tokens immediately while
     * retaining the user's messages.
     */
    public function deactivate(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            $user->forceFill(['status' => 'deactivated'])->save();

            // Invalidate web sessions and API tokens immediately.
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->tokens()->delete();

            $this->audit->record('account_deactivated', $actor->id, User::class, $user->id, [
                'username' => $user->username,
            ]);
        });
    }

    public function reactivate(User $user, User $actor): void
    {
        $user->forceFill(['status' => 'active', 'failed_attempts' => 0, 'locked_until' => null])->save();

        $this->audit->record('account_reactivated', $actor->id, User::class, $user->id);
    }
}
