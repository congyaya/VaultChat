<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for department/channel administration: create a
// department, create a channel inside it, then add and remove a member. The
// chain creates real {id} targets so each step acts on the previous one's
// output. Run as a Super Admin (authority spans every department via Gate).
class AdminChannelApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_department_channel_and_manage_members(): void
    {
        $super = User::factory()->superAdmin()->create();
        $member = User::factory()->create();

        // 1. Create a department.
        $deptId = $this->actingAs($super, 'sanctum')
            ->postJson('/api/admin/departments', ['name' => 'Compliance Office'])
            ->assertCreated()
            ->assertJsonPath('msg', 'Department created.')
            ->json('data.id');
        $this->assertDatabaseHas('departments', ['id' => $deptId, 'name' => 'Compliance Office']);

        // 2. Create a channel inside that department.
        $channelId = $this->actingAs($super, 'sanctum')
            ->postJson('/api/admin/channels', [
                'name' => 'Compliance Desk',
                'department_id' => $deptId,
            ])
            ->assertCreated()
            ->assertJsonPath('msg', 'Channel created.')
            ->json('data.id');
        $this->assertDatabaseHas('channels', ['id' => $channelId, 'name' => 'Compliance Desk']);

        // 3. Add a member to the new channel.
        $this->actingAs($super, 'sanctum')
            ->postJson("/api/admin/channels/{$channelId}/members", ['user_id' => $member->id])
            ->assertCreated()
            ->assertJsonPath('msg', 'Member added.');
        $this->assertDatabaseHas('channel_user', [
            'channel_id' => $channelId,
            'user_id' => $member->id,
        ]);

        // 4. Remove that member again.
        $this->actingAs($super, 'sanctum')
            ->deleteJson("/api/admin/channels/{$channelId}/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('msg', 'Member removed.');
        $this->assertDatabaseMissing('channel_user', [
            'channel_id' => $channelId,
            'user_id' => $member->id,
        ]);
    }
}
