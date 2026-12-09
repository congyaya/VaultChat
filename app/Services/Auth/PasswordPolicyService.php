<?php

namespace App\Services\Auth;

use App\Models\PasswordHistory;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Enforces the password policy: complexity, length, reuse prohibition, expiry.
class PasswordPolicyService
{
    /**
     * Validate password complexity. Returns an array of human-readable errors
     * (empty array means the password satisfies the policy).
     *
     * @return array<int, string>
     */
    public function complexityErrors(string $password): array
    {
        $min = (int) config('vaultchat.auth.password_min_length');
        $errors = [];

        if (strlen($password) < $min) {
            $errors[] = "Password must be at least {$min} characters long.";
        }
        if (! preg_match('/[A-Z]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter.';
        }
        if (! preg_match('/[a-z]/', $password)) {
            $errors[] = 'Password must contain at least one lowercase letter.';
        }
        if (! preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one digit.';
        }
        if (! preg_match('/[^A-Za-z0-9]/', $password)) {
            $errors[] = 'Password must contain at least one special character.';
        }

        return $errors;
    }

    public function satisfiesComplexity(string $password): bool
    {
        return $this->complexityErrors($password) === [];
    }

    /**
     * Whether the plaintext password matches any of the user's recent hashes
     * (the configured number of generations), which would violate reuse rules.
     */
    public function violatesReuse(User $user, string $newPassword): bool
    {
        $generations = (int) config('vaultchat.auth.password_history');

        $recent = PasswordHistory::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($generations)
            ->pluck('password_hash');

        // Also consider the current password as part of the history window.
        $candidates = $recent->push($user->password)->filter()->unique();

        foreach ($candidates as $hash) {
            if (Hash::check($newPassword, $hash)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Persist a new password hash into the user's history, trimming to the
     * configured number of generations.
     */
    public function recordHistory(User $user, string $hash): void
    {
        PasswordHistory::create([
            'user_id' => $user->id,
            'password_hash' => $hash,
            'created_at' => now(),
        ]);

        $generations = (int) config('vaultchat.auth.password_history');

        $keepIds = PasswordHistory::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($generations)
            ->pluck('id');

        PasswordHistory::query()
            ->where('user_id', $user->id)
            ->whereNotIn('id', $keepIds)
            ->delete();
    }

    /**
     * Whether the user's password has passed the expiry window.
     */
    public function isExpired(User $user): bool
    {
        $days = (int) config('vaultchat.auth.password_expiry_days');
        $changedAt = $user->password_changed_at;

        if ($changedAt === null) {
            return true; // never set a password change timestamp -> force rotation
        }

        return $changedAt->copy()->addDays($days)->isPast();
    }
}
