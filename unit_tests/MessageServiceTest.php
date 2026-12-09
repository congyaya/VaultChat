<?php

namespace VaultChat\UnitTests;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\MessageService;
use App\Services\Security\EncryptionService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Core message pipeline against the real schema: encryption at rest, the
// deduplication fingerprint, suppression, and soft-delete tombstones.
class MessageServiceTest extends TestCase
{
    use RefreshDatabase;

    private MessageService $messages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->messages = $this->app->make(MessageService::class);
    }

    private function channelWithMember(User $user): Channel
    {
        $channel = Channel::factory()->create();
        $channel->members()->attach($user->id, ['channel_role' => 'member']);

        return $channel;
    }

    public function test_message_body_is_encrypted_at_rest(): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $message = $this->messages->send($user, $channel, 'Sensitive compliance note.');

        // The stored ciphertext must not contain the plaintext.
        $this->assertNotNull($message->body_ciphertext);
        $this->assertStringNotContainsString('Sensitive compliance note.', (string) $message->body_ciphertext);

        // But it decrypts back to the original via the encryption service.
        $plain = $this->app->make(EncryptionService::class)
            ->decrypt($message->body_ciphertext, $message->body_iv);
        $this->assertSame('Sensitive compliance note.', $plain);
    }

    public function test_resend_with_same_dedup_key_collapses_to_original(): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $first = $this->messages->send($user, $channel, 'Hello team', ['dedup_key' => 'abc-123']);
        $second = $this->messages->send($user, $channel, 'Hello team', ['dedup_key' => 'abc-123']);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Message::query()->where('channel_id', $channel->id)->count());
    }

    public function test_empty_body_is_rejected(): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $this->expectException(DomainException::class);
        $this->messages->send($user, $channel, '   ');
    }

    public function test_decrypt_body_returns_tombstone_after_delete(): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $message = $this->messages->send($user, $channel, 'To be removed');
        $this->messages->delete($user, $message);

        $this->assertSame(
            config('vaultchat.messages.tombstone_text'),
            $this->messages->decryptBody($message->fresh())
        );
    }

    public function test_fanout_creates_read_receipts_for_members(): void
    {
        $sender = User::factory()->create();
        $other = User::factory()->create();
        $channel = $this->channelWithMember($sender);
        $channel->members()->attach($other->id, ['channel_role' => 'member']);

        $message = $this->messages->send($sender, $channel, 'Status update');

        // Sender's own receipt is read; the other member's is delivered-unread.
        $this->assertDatabaseHas('message_reads', [
            'message_id' => $message->id,
            'user_id' => $sender->id,
        ]);
        $unread = DB::table('message_reads')
            ->where('message_id', $message->id)
            ->where('user_id', $other->id)
            ->whereNull('read_at')
            ->exists();
        $this->assertTrue($unread);
    }
}
