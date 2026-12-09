<?php

namespace VaultChat\UnitTests;

use App\Models\User;
use App\Services\Auth\AuthenticationService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

// Local credential verification, failed-attempt lockout, and password policy
// enforcement against the real users table.
class AuthenticationServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuthenticationService $auth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auth = $this->app->make(AuthenticationService::class);
    }

    public function test_valid_credentials_authenticate(): void
    {
        $user = User::factory()->create([
            'username' => 'casey',
            'password' => Hash::make('Compliance!2026'),
        ]);

        $authenticated = $this->auth->attempt('casey', 'Compliance!2026');
        $this->assertSame($user->id, $authenticated->id);
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create([
            'username' => 'casey',
            'password' => Hash::make('Compliance!2026'),
        ]);

        $this->expectException(DomainException::class);
        $this->auth->attempt('casey', 'WrongPassword!1');
    }

    public function test_unknown_username_is_rejected(): void
    {
        $this->expectException(DomainException::class);
        $this->auth->attempt('nobody', 'whatever');
    }

    public function test_account_locks_after_max_failed_attempts(): void
    {
        $user = User::factory()->create([
            'username' => 'locky',
            'password' => Hash::make('Compliance!2026'),
        ]);

        $max = (int) config('vaultchat.auth.max_failed_attempts');
        for ($i = 0; $i < $max; $i++) {
            try {
                $this->auth->attempt('locky', 'badpass');
            } catch (DomainException $e) {
                // expected per failed attempt
            }
        }

        $this->assertTrue($user->fresh()->isLocked());

        // Even with the correct password, a locked account is refused.
        $this->expectException(DomainException::class);
        $this->auth->attempt('locky', 'Compliance!2026');
    }

    public function test_deactivated_account_cannot_log_in(): void
    {
        User::factory()->deactivated()->create([
            'username' => 'gone',
            'password' => Hash::make('Compliance!2026'),
        ]);

        $this->expectException(DomainException::class);
        $this->auth->attempt('gone', 'Compliance!2026');
    }

    public function test_set_password_rejects_reused_password(): void
    {
        $user = User::factory()->create();
        $this->auth->setPassword($user, 'FirstPass!2026');

        $this->expectException(DomainException::class);
        // Reusing the just-set password violates the reuse policy.
        $this->auth->setPassword($user->fresh(), 'FirstPass!2026');
    }
}
