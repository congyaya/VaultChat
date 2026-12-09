<?php

namespace VaultChat\FeatureTests;

use App\Models\Department;
use App\Models\RetentionPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Item A (Issue #11): GET /api/admin/retention stays reachable by every admin so
// they can read the non-sensitive config (allowed_days / default_days) needed to
// set per-channel windows. But the organization-wide retention value is
// Super-Admin-only information: org-wide retention is mutated under super.admin,
// so the READ must be scoped the same way. A Department Admin must never learn
// the org-wide window from this endpoint.
class RetentionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // An organization-wide retention policy exists with a concrete window.
        RetentionPolicy::query()->create(['scope' => 'organization', 'retention_days' => 90]);
    }

    public function test_super_admin_sees_the_organization_wide_retention_value(): void
    {
        $super = User::factory()->superAdmin()->create();

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/admin/retention')
            ->assertOk()
            ->assertJsonPath('data.organization_days', 90)
            ->assertJsonPath('data.default_days', (int) config('vaultchat.retention.default_days'));
    }

    public function test_department_admin_does_not_see_the_organization_wide_retention_value(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        $response = $this->actingAs($deptAdmin, 'sanctum')
            ->getJson('/api/admin/retention')
            ->assertOk()
            // The non-sensitive config is still served to department admins.
            ->assertJsonPath('data.default_days', (int) config('vaultchat.retention.default_days'));

        // The org-wide value is redacted (null), never the real 90-day window.
        $response->assertJsonPath('data.organization_days', null);
        $this->assertNull($response->json('data.organization_days'));
    }
}
