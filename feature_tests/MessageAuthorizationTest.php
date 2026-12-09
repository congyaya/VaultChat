<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Regression for Item 2 object-level authorization on message endpoints:
//  - delete is restricted to the sender or a channel-scoped admin;
//  - star / unstar require channel view access;
//  - non-members are rejected rather than acting on a message by guessed id.
class MessageAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Channel $channel;
    private User $sender;
    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $this->dept->id]);
        $this->sender = User::factory()->create(['department_id' => $this->dept->id]);
        $this->joinChannel($this->channel, $this->sender);

        $this->message = Message::factory()->withBody('Original message')->create([
            'channel_id' => $this->channel->id,
            'sender_id' => $this->sender->id,
        ]);
    }

    public function test_sender_can_delete_own_message(): void
    {
        $this->actingAs($this->sender, 'sanctum')
            ->deleteJson("/api/messages/{$this->message->id}")
            ->assertOk();

        $this->assertNotNull($this->message->fresh()->deleted_at);
    }

    public function test_plain_member_cannot_delete_another_members_message(): void
    {
        $member = User::factory()->create(['department_id' => $this->dept->id]);
        $this->joinChannel($this->channel, $member);

        $this->actingAs($member, 'sanctum')
            ->deleteJson("/api/messages/{$this->message->id}")
            ->assertForbidden();

        $this->assertNull($this->message->fresh()->deleted_at);
    }

    public function test_non_member_cannot_delete_message(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->deleteJson("/api/messages/{$this->message->id}")
            ->assertForbidden();

        $this->assertNull($this->message->fresh()->deleted_at);
    }

    public function test_channel_scoped_department_admin_can_delete_message(): void
    {
        $deptAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => $this->dept->id,
        ]);

        $this->actingAs($deptAdmin, 'sanctum')
            ->deleteJson("/api/messages/{$this->message->id}")
            ->assertOk();

        $this->assertNotNull($this->message->fresh()->deleted_at);
    }

    public function test_admin_of_other_department_cannot_delete_message(): void
    {
        $foreignAdmin = User::factory()->departmentAdmin()->create([
            'department_id' => Department::factory()->create()->id,
        ]);

        $this->actingAs($foreignAdmin, 'sanctum')
            ->deleteJson("/api/messages/{$this->message->id}")
            ->assertForbidden();

        $this->assertNull($this->message->fresh()->deleted_at);
    }

    public function test_member_can_star_message_in_their_channel(): void
    {
        $this->actingAs($this->sender, 'sanctum')
            ->postJson("/api/messages/{$this->message->id}/star")
            ->assertCreated();

        $this->assertDatabaseHas('stars', [
            'message_id' => $this->message->id,
            'user_id' => $this->sender->id,
        ]);
    }

    public function test_non_member_cannot_star_message(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->postJson("/api/messages/{$this->message->id}/star")
            ->assertForbidden();

        $this->assertDatabaseMissing('stars', [
            'message_id' => $this->message->id,
            'user_id' => $outsider->id,
        ]);
    }
}
