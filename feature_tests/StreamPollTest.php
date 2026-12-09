<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Coverage for the real-time poll fallback endpoint (GET /api/poll). The SSE
// stream (GET /api/stream) is a long-lived StreamedResponse that cannot be
// asserted cleanly in-harness, so we cover the documented poll fallback, which
// shares the same channel-scoped query: it requires authentication, returns the
// documented envelope for a member, and surfaces only messages from channels the
// caller belongs to — an outsider never sees another channel's messages.
class StreamPollTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;
    private User $member;
    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $dept->id]);
        $this->member = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($this->channel, $this->member);

        $this->message = Message::factory()->withBody('Realtime payload')->create([
            'channel_id' => $this->channel->id,
            'sender_id' => $this->member->id,
        ]);
    }

    public function test_member_poll_returns_their_channel_messages_with_expected_shape(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->getJson('/api/poll?last_id=0')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['cursor', 'messages', 'unread_total', 'notifications_unread'],
            ])
            ->assertJsonPath('data.messages.0.id', $this->message->id);
    }

    public function test_outsider_poll_excludes_other_channel_messages(): void
    {
        $outsider = User::factory()->create();

        $response = $this->actingAs($outsider, 'sanctum')
            ->getJson('/api/poll?last_id=0')
            ->assertOk();

        // The outsider belongs to no channel that holds the message, so it must
        // never appear in their feed (channel-scoped access on the poll query).
        $ids = collect($response->json('data.messages'))->pluck('id');
        $this->assertFalse($ids->contains($this->message->id));
    }

    public function test_poll_requires_authentication(): void
    {
        $this->getJson('/api/poll')->assertUnauthorized();
    }
}
