<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Regression for Item 2: a typing signal may only be broadcast into a channel
// the caller can actually view. A bare existing channel id is not enough — a
// non-member must be rejected so presence cannot be probed across channels.
class PresenceTypingTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $dept->id]);
    }

    public function test_member_can_send_typing_signal(): void
    {
        $member = User::factory()->create();
        $this->joinChannel($this->channel, $member);

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/presence/typing', ['channel_id' => $this->channel->id])
            ->assertOk();
    }

    public function test_non_member_cannot_send_typing_signal(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->postJson('/api/presence/typing', ['channel_id' => $this->channel->id])
            ->assertForbidden();
    }

    public function test_authenticated_user_can_record_a_heartbeat(): void
    {
        // Heartbeats are not channel-scoped: any authenticated, active user may
        // report presence. Assert the documented success contract (state online).
        $member = User::factory()->create();

        $this->actingAs($member, 'sanctum')
            ->postJson('/api/presence/heartbeat')
            ->assertOk()
            ->assertJsonPath('data.state', 'online');
    }

    public function test_unauthenticated_heartbeat_is_rejected(): void
    {
        $this->postJson('/api/presence/heartbeat')->assertUnauthorized();
    }
}
