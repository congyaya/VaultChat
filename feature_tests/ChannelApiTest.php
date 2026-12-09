<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\Pin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for the channel navigation surface: list, show,
// mute, pin/unpin, and the paginated message listing. Each case asserts the
// documented JSON contract and, where natural, the persisted effect.
class ChannelApiTest extends TestCase
{
    use RefreshDatabase;

    private Department $dept;
    private Channel $channel;
    private User $member;
    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dept = Department::factory()->create();
        $this->channel = Channel::factory()->create([
            'department_id' => $this->dept->id,
            'name' => 'Operations Desk',
        ]);
        $this->member = User::factory()->create(['department_id' => $this->dept->id]);
        $this->joinChannel($this->channel, $this->member);

        $this->message = Message::factory()->withBody('First message')->create([
            'channel_id' => $this->channel->id,
            'sender_id' => $this->member->id,
        ]);
    }

    public function test_member_lists_their_channels(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/channels')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->channel->id)
            ->assertJsonPath('data.0.name', 'Operations Desk')
            ->assertJsonStructure(['data' => [['id', 'name', 'type', 'unread_count', 'muted']]]);
    }

    public function test_member_views_a_single_channel(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->getJson("/api/channels/{$this->channel->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $this->channel->id)
            ->assertJsonPath('data.name', 'Operations Desk')
            ->assertJsonPath('data.muted', false);
    }

    public function test_member_can_mute_a_channel(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->postJson("/api/channels/{$this->channel->id}/mute", ['muted' => true])
            ->assertOk()
            ->assertJsonPath('data.muted', true)
            ->assertJsonPath('msg', 'Channel mute updated.');

        // The mute is persisted on the membership pivot.
        $this->assertNotNull(
            $this->channel->members()->where('users.id', $this->member->id)->first()->pivot->muted_at
        );
    }

    public function test_member_can_pin_and_unpin_a_message(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->postJson("/api/channels/{$this->channel->id}/pin", ['message_id' => $this->message->id])
            ->assertCreated()
            ->assertJsonPath('msg', 'Message pinned.')
            ->assertJsonStructure(['data' => ['pin_id']]);

        $this->assertDatabaseHas('pins', [
            'channel_id' => $this->channel->id,
            'message_id' => $this->message->id,
        ]);

        $this->actingAs($this->member, 'sanctum')
            ->deleteJson("/api/channels/{$this->channel->id}/pin", ['message_id' => $this->message->id])
            ->assertOk()
            ->assertJsonPath('msg', 'Message unpinned.');

        $this->assertSame(0, Pin::query()->where('channel_id', $this->channel->id)->count());
    }

    public function test_member_lists_channel_messages_with_pagination(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->getJson("/api/channels/{$this->channel->id}/messages")
            ->assertOk()
            ->assertJsonPath('data.messages.0.id', $this->message->id)
            ->assertJsonStructure([
                'data' => [
                    'messages',
                    'pagination' => ['current_page', 'last_page', 'total'],
                ],
            ]);
    }
}
