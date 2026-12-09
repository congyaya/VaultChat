<?php

namespace VaultChat\UnitTests;

use App\Models\User;
use App\Services\Auth\PasswordPolicyService;

// Password complexity and expiry policy. Complexity/expiry checks are pure and
// require no database (reuse/history are covered by the DB-backed auth tests).
class PasswordPolicyServiceTest extends TestCase
{
    private PasswordPolicyService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PasswordPolicyService();
    }

    public function test_strong_password_passes_complexity(): void
    {
        $this->assertSame([], $this->service->complexityErrors('Compliance!2026'));
        $this->assertTrue($this->service->satisfiesComplexity('Compliance!2026'));
    }

    public function test_short_password_is_rejected(): void
    {
        $errors = $this->service->complexityErrors('Ab1!');
        $this->assertNotEmpty($errors);
        $this->assertFalse($this->service->satisfiesComplexity('Ab1!'));
    }

    public function test_missing_character_classes_are_reported(): void
    {
        // Lowercase only, long enough: missing upper, digit, special.
        $errors = $this->service->complexityErrors('abcdefghijklmnop');
        $this->assertContains('Password must contain at least one uppercase letter.', $errors);
        $this->assertContains('Password must contain at least one digit.', $errors);
        $this->assertContains('Password must contain at least one special character.', $errors);
    }

    public function test_never_changed_password_is_expired(): void
    {
        $user = new User();
        $user->password_changed_at = null;
        $this->assertTrue($this->service->isExpired($user));
    }

    public function test_recently_changed_password_is_not_expired(): void
    {
        $user = new User();
        $user->password_changed_at = now();
        $this->assertFalse($this->service->isExpired($user));
    }

    public function test_password_past_expiry_window_is_expired(): void
    {
        $user = new User();
        $user->password_changed_at = now()->subDays(100); // policy window is 90 days
        $this->assertTrue($this->service->isExpired($user));
    }
}
