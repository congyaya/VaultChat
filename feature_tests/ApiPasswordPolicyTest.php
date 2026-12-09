<?php

namespace VaultChat\FeatureTests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Item 2a (API password expiry): the API counterpart to the web redirect proven
// in WebSessionTest. An authenticated user whose password has passed the expiry
// window is denied on every password.policy-protected API endpoint with the
// documented JSON error contract {"code":..,"msg":..}, while the change-password
// endpoint stays reachable so the user can remediate. A healthy user is allowed
// through. This guards EnforcePasswordPolicy, the token-API sibling of the web
// EnforcePasswordPolicyWeb guard.
class ApiPasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_password_is_denied_on_a_protected_api_endpoint(): void
    {
        $user = User::factory()->create([
            'password_changed_at' => now()->subDays(3650),
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/auth/me')
            ->assertForbidden()
            ->assertJsonPath('code', 403)
            ->assertJsonPath('msg', 'Your password has expired. Please change it before continuing.');
    }

    public function test_healthy_password_passes_the_same_endpoint(): void
    {
        $user = User::factory()->create([
            'password_changed_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.username', $user->username);
    }

    public function test_expired_password_may_still_reach_the_change_password_endpoint(): void
    {
        // The remediation endpoint is exempt from the expiry guard; otherwise the
        // expired user would be locked out with no way to rotate their password.
        // We submit an invalid payload so the request is rejected by validation
        // (422), NOT by the expiry guard (403) — proving the guard let it through.
        $user = User::factory()->create([
            'password_changed_at' => now()->subDays(3650),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/password', [])
            ->assertStatus(422);
    }
}
