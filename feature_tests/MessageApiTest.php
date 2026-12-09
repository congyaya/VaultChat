<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\Star;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for the message-edit and unstar endpoints. Sender
// authorization and delete/star access control are proven in
// MessageAuthorizationTest; this suite asserts the success contracts those
// negative tests do not exercise.
class MessageApiTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;
    private User $author;
    private Message $message;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $dept->id]);
        $this->author = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($this->channel, $this->author);

        $this->message = Message::factory()->withBody('Original body')->create([
            'channel_id' => $this->channel->id,
            'sender_id' => $this->author->id,
        ]);
    }

    public function test_author_can_edit_own_message_within_window(): void
    {
        $this->actingAs($this->author, 'sanctum')
            ->patchJson("/api/messages/{$this->message->id}", ['body' => 'Edited body'])
            ->assertOk()
            ->assertJsonPath('msg', 'Message updated.')
            ->assertJsonPath('data.id', $this->message->id)
            ->assertJsonPath('data.body', 'Edited body')
            ->assertJsonPath('data.edited', true);

        // The edit is persisted (edited_at stamped).
        $this->assertNotNull($this->message->fresh()->edited_at);
    }

    public function test_member_can_unstar_a_previously_starred_message(): void
    {
        // Seed an existing star so unstar has something to remove.
        Star::create([
            'user_id' => $this->author->id,
            'message_id' => $this->message->id,
        ]);

        $this->actingAs($this->author, 'sanctum')
            ->deleteJson("/api/messages/{$this->message->id}/star")
            ->assertOk()
            ->assertJsonPath('msg', 'Message unstarred.');

        $this->assertDatabaseMissing('stars', [
            'user_id' => $this->author->id,
            'message_id' => $this->message->id,
        ]);
    }
}
