<?php

namespace VaultChat\FeatureTests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for the credential auth surface that the other
// suites only exercise indirectly: login issues a session + bearer token, and
// logout tears the session down. The expiry/remediation behaviour of
// /api/auth/password is proven separately in ApiPasswordPolicyTest.
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    // The factory seeds this known-strong password (satisfies the policy).
    private const PASSWORD = 'Compliance!2026';

    public function test_login_with_valid_credentials_returns_user_and_token(): void
    {
        $user = User::factory()->create();

        $response = $this->postJson('/api/auth/login', [
            'username' => $user->username,
            'password' => self::PASSWORD,
        ])->assertOk();

        $response
            ->assertJsonPath('msg', 'Logged in.')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.username', $user->username)
            ->assertJsonPath('data.password_expired', false)
            ->assertJsonStructure(['data' => ['user', 'token', 'password_expired']]);

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('msg', 'Logged out.');
    }
}
