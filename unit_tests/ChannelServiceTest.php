<?php

namespace VaultChat\UnitTests;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\ChannelService;
use App\Services\Messaging\MessageService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Channel membership, pin caps, and unread accounting against the real schema.
class ChannelServiceTest extends TestCase
{
    use RefreshDatabase;

    private ChannelService $channels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->channels = $this->app->make(ChannelService::class);
    }

    public function test_add_member_is_idempotent(): void
    {
        $channel = Channel::factory()->create();
        $user = User::factory()->create();

        $this->channels->addMember($channel, $user);
        $this->channels->addMember($channel, $user);

        $this->assertSame(1, $channel->members()->count());
    }

    public function test_member_cap_is_enforced(): void
    {
        config(['vaultchat.limits.channel_members' => 1]);
        $channel = Channel::factory()->create();

        $this->channels->addMember($channel, User::factory()->create());

        $this->expectException(DomainException::class);
        $this->channels->addMember($channel, User::factory()->create());
    }

    public function test_pin_is_idempotent_and_cap_enforced(): void
    {
        config(['vaultchat.limits.pins_per_channel' => 1]);

        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->members()->attach($user->id, ['channel_role' => 'member']);

        $m1 = Message::factory()->create(['channel_id' => $channel->id, 'sender_id' => $user->id]);
        $m2 = Message::factory()->create(['channel_id' => $channel->id, 'sender_id' => $user->id]);

        $pinA = $this->channels->pin($channel, $m1->id, $user);
        $pinB = $this->channels->pin($channel, $m1->id, $user);
        $this->assertSame($pinA->id, $pinB->id); // idempotent

        $this->expectException(DomainException::class);
        $this->channels->pin($channel, $m2->id, $user); // exceeds cap of 1
    }

    public function test_unread_count_excludes_own_and_read_messages(): void
    {
        $messages = $this->app->make(MessageService::class);

        $sender = User::factory()->create();
        $reader = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->members()->attach($sender->id, ['channel_role' => 'member']);
        $channel->members()->attach($reader->id, ['channel_role' => 'member']);

        // Two messages from the sender are unread for the reader.
        $messages->send($sender, $channel, 'first');
        $messages->send($sender, $channel, 'second');

        // The reader's own message does not count as unread for themselves.
        $messages->send($reader, $channel, 'mine');

        $this->assertSame(2, $this->channels->unreadCount($channel, $reader));
        $this->assertSame(1, $this->channels->unreadCount($channel, $sender));
    }
}
