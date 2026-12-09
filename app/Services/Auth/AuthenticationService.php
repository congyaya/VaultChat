<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Local credential verification with failed-attempt lockout. No external IdP.
class AuthenticationService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly PasswordPolicyService $passwords,
    ) {}

    /**
     * Verify a username/password pair, applying lockout rules.
     * Returns the authenticated user, or throws a DomainException on failure.
     */
    public function attempt(string $username, string $password, ?string $ip = null): User
    {
        /** @var User|null $user */
        $user = User::query()->where('username', $username)->first();

        // Uniform failure messaging avoids username enumeration.
        if ($user === null) {
            throw DomainException::unprocessable('Invalid credentials.');
        }

        if (! $user->isActive()) {
            $this->audit->record('login_denied_inactive', $user->id, User::class, $user->id, [], $ip);
            throw DomainException::forbidden('This account is deactivated.');
        }

        if ($user->isLocked()) {
            throw DomainException::forbidden('Account is temporarily locked. Try again later.');
        }

        if (! Hash::check($password, $user->password)) {
            $this->registerFailure($user, $ip);
            throw DomainException::unprocessable('Invalid credentials.');
        }

        // Success: reset failure counters.
        $user->forceFill([
            'failed_attempts' => 0,
            'locked_until' => null,
            'last_active_at' => now(),
        ])->save();

        $this->audit->record('login_success', $user->id, User::class, $user->id, [], $ip);

        return $user;
    }

    /**
     * Increment failure counter and lock the account when the threshold is hit.
     */
    private function registerFailure(User $user, ?string $ip): void
    {
        $max = (int) config('vaultchat.auth.max_failed_attempts');
        $lockMinutes = (int) config('vaultchat.auth.lockout_minutes');

        DB::transaction(function () use ($user, $max, $lockMinutes, $ip) {
            $user->increment('failed_attempts');
            $user->refresh();

            $this->audit->record('login_failed', $user->id, User::class, $user->id, [
                'failed_attempts' => $user->failed_attempts,
            ], $ip);

            if ($user->failed_attempts >= $max) {
                $user->forceFill([
                    'locked_until' => now()->addMinutes($lockMinutes),
                    'failed_attempts' => 0,
                ])->save();

                $this->audit->record('account_locked', $user->id, User::class, $user->id, [
                    'lock_minutes' => $lockMinutes,
                ], $ip);
            }
        });
    }

    /**
     * Set/replace a user's password subject to complexity and reuse rules.
     */
    public function setPassword(User $user, string $newPassword): void
    {
        $errors = $this->passwords->complexityErrors($newPassword);
        if ($errors !== []) {
            throw DomainException::unprocessable(implode(' ', $errors));
        }

        if ($this->passwords->violatesReuse($user, $newPassword)) {
            $generations = (int) config('vaultchat.auth.password_history');
            throw DomainException::unprocessable(
                "Password may not match any of your last {$generations} passwords."
            );
        }

        $hash = Hash::make($newPassword);

        $user->forceFill([
            'password' => $hash,
            'password_changed_at' => now(),
        ])->save();

        $this->passwords->recordHistory($user, $hash);

        $this->audit->record('password_changed', $user->id, User::class, $user->id);
    }
}
