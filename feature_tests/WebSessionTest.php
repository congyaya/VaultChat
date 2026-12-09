<?php

namespace VaultChat\FeatureTests;

use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Livewire\Livewire;

// Web (session) surface coverage: route guards, the session login flow, and the
// CSRF / stateful-guard wiring that protects the browser-driven workspace.
class WebSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_workspace_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_authenticated_active_user_can_view_workspace(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertOk();
    }

    public function test_guest_can_view_login_page(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_authenticated_user_is_redirected_away_from_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/login')->assertRedirect('/');
    }

    public function test_login_component_authenticates_and_starts_a_session(): void
    {
        $user = User::factory()->create([
            'username' => 'casework.lee',
            // Matches the UserFactory default hashed password.
        ]);

        Livewire::test(Login::class)
            ->set('username', 'casework.lee')
            ->set('password', 'Compliance!2026')
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect(route('workspace'));

        $this->assertTrue(Auth::check());
        $this->assertSame($user->id, Auth::id());
    }

    public function test_invalid_credentials_keep_the_session_unauthenticated(): void
    {
        User::factory()->create(['username' => 'casework.lee']);

        Livewire::test(Login::class)
            ->set('username', 'casework.lee')
            ->set('password', 'wrong-password')
            ->call('authenticate')
            ->assertHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    public function test_deactivated_user_cannot_reach_workspace(): void
    {
        $user = User::factory()->deactivated()->create();

        // The active-account guard rejects a deactivated session (403) and
        // invalidates it rather than serving the workspace.
        $this->actingAs($user)->get('/')->assertForbidden();
    }

    public function test_expired_password_web_session_is_forced_into_change_flow(): void
    {
        // The web counterpart to the deactivated-account denial: a session
        // authenticated, still-active user whose password is past the expiry
        // window is bounced out of the workspace and into the change-password
        // flow by the password.policy.web middleware guarding '/'.
        $user = User::factory()->create([
            'password_changed_at' => now()->subDays(3650),
        ]);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('password.expired'));
    }

    public function test_web_routes_are_csrf_protected(): void
    {
        $webGroup = $this->app['router']->getMiddlewareGroups()['web'];

        // The framework's CSRF middleware (ValidateCsrfToken in Laravel 11,
        // historically VerifyCsrfToken) must guard the session-based web group.
        $hasCsrf = collect($webGroup)
            ->contains(fn ($middleware) => is_string($middleware) && str_contains($middleware, 'CsrfToken'));

        $this->assertTrue($hasCsrf, 'The web middleware group must include CSRF protection.');
    }

    public function test_api_group_uses_the_stateful_sanctum_guard(): void
    {
        $groups = $this->app['router']->getMiddlewareGroups();

        $this->assertContains(EnsureFrontendRequestsAreStateful::class, $groups['api']);
    }
}
