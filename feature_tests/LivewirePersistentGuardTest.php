<?php

namespace VaultChat\FeatureTests;

use App\Http\Middleware\EnforceActiveAccount;
use App\Http\Middleware\EnforcePasswordPolicyWeb;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

// Item 1 (security): the session guards that protect the GET '/' workspace must
// also protect every subsequent Livewire component update (POST /livewire/update).
// Livewire only re-runs the default web + auth middleware on an update, so the
// password-expiry and active-account guards are registered as Livewire
// "persistent middleware" (see AppServiceProvider::boot). Without that, a session
// whose password expired (or whose account was deactivated) mid-session could
// keep driving component actions, bypassing the redirect/denial enforced on the
// initial page load.
//
// Why this proof is faithful to the harness: Livewire::test() deliberately runs
// the component WITHOUT middleware, so it cannot exercise this fix. A real HTTP
// POST to /livewire/update, however, runs the full middleware stack (only CSRF is
// bypassed under PHPUnit), and Livewire's persistent-middleware mechanism fires on
// that real endpoint. So we drive a genuine round-trip: render the workspace while
// the account is healthy to capture its real component snapshot, then flip the
// account into the expired / deactivated state and replay an update with that
// snapshot. The guard must now intercept the update.
class LivewirePersistentGuardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Render GET '/' as the given (healthy) user and return the workspace
     * component's verbatim snapshot. The snapshot must be replayed exactly: its
     * checksum is bound to the original bytes, so we only HTML-entity-decode the
     * attribute value, never re-encode the JSON itself.
     */
    private function captureWorkspaceSnapshot(User $user): string
    {
        $html = $this->actingAs($user)->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/wire:snapshot="([^"]*)"/', $html, $matches));

        return html_entity_decode($matches[1], ENT_QUOTES);
    }

    /**
     * Replay a no-op update for the captured workspace component as the user.
     */
    private function replayWorkspaceUpdate(User $user, string $snapshot)
    {
        return $this->actingAs($user)->postJson('/livewire/update', [
            'components' => [[
                'snapshot' => $snapshot,
                'updates' => (object) [],
                'calls' => [],
            ]],
        ]);
    }

    public function test_session_guards_are_registered_as_persistent_livewire_middleware(): void
    {
        // Both guards live in Livewire's persistent-middleware registry, so they
        // are eligible to re-run on every component update.
        $persistent = Livewire::getPersistentMiddleware();
        $this->assertContains(EnforceActiveAccount::class, $persistent);
        $this->assertContains(EnforcePasswordPolicyWeb::class, $persistent);

        // And they are actually on the workspace route, which is where workspace
        // components are first loaded. Livewire re-applies a persistent middleware
        // only when it also guards the component's originating route, so this
        // intersection is what makes the guards fire on /livewire/update. We
        // resolve the route's middleware the same way the mechanism does.
        $route = Route::getRoutes()->getByName('workspace');
        $gathered = app('router')->gatherRouteMiddleware($route);
        $this->assertContains(EnforceActiveAccount::class, $gathered);
        $this->assertContains(EnforcePasswordPolicyWeb::class, $gathered);
    }

    public function test_expired_password_is_redirected_on_a_livewire_update(): void
    {
        // Healthy at render time so the workspace (and its snapshot) is reachable.
        $user = User::factory()->create(['password_changed_at' => now()]);
        $snapshot = $this->captureWorkspaceSnapshot($user);

        // Password lapses mid-session.
        $user->forceFill(['password_changed_at' => now()->subDays(3650)])->save();

        // The update is bounced into the change-password flow instead of running.
        $this->replayWorkspaceUpdate($user, $snapshot)
            ->assertRedirect(route('password.expired'));
    }

    public function test_deactivated_account_is_blocked_on_a_livewire_update(): void
    {
        $user = User::factory()->create();
        $snapshot = $this->captureWorkspaceSnapshot($user);

        // Account is deactivated mid-session.
        $user->forceFill(['status' => 'deactivated'])->save();

        // The update is denied (403) with the documented JSON error contract,
        // rather than being allowed to mutate state.
        $this->replayWorkspaceUpdate($user, $snapshot)
            ->assertForbidden()
            ->assertJsonPath('code', 403);
    }
}
