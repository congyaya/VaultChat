<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for retention administration: set a per-channel
// window, set the organization-wide window, and run an on-demand purge. The
// read endpoint and its org-value scoping are covered in RetentionVisibilityTest.
class AdminRetentionApiTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->superAdmin()->create();
    }

    public function test_super_admin_sets_per_channel_retention(): void
    {
        $channel = Channel::factory()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        $this->actingAs($this->super, 'sanctum')
            ->putJson("/api/admin/retention/channels/{$channel->id}", ['retention_days' => 30])
            ->assertOk()
            ->assertJsonPath('msg', 'Channel retention updated.')
            ->assertJsonPath('data.retention_days', 30)
            ->assertJsonPath('data.channel_id', $channel->id);

        $this->assertSame(30, (int) $channel->fresh()->retention_days);
    }

    public function test_super_admin_sets_organization_retention(): void
    {
        $this->actingAs($this->super, 'sanctum')
            ->putJson('/api/admin/retention/organization', ['retention_days' => 365])
            ->assertOk()
            ->assertJsonPath('msg', 'Organization retention updated.')
            ->assertJsonPath('data.organization_days', 365);

        $this->assertDatabaseHas('retention_policies', [
            'scope' => 'organization',
            'retention_days' => 365,
        ]);
    }

    public function test_super_admin_can_purge_expired_messages(): void
    {
        $this->actingAs($this->super, 'sanctum')
            ->postJson('/api/admin/retention/purge')
            ->assertOk()
            ->assertJsonStructure(['data' => ['purged']]);
    }
}
