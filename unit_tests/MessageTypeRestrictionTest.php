<?php

namespace VaultChat\UnitTests;

use App\Enums\MessageType;
use App\Models\Channel;
use App\Models\User;
use App\Services\Messaging\MessageService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Sec#4: clients may only author text/image/voice/file messages. Privileged
// types (system, notification, task_card) are reserved for server-side services
// and must be rejected when supplied through the user-facing send pipeline.
class MessageTypeRestrictionTest extends TestCase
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

    public function test_user_authored_set_contains_only_safe_types(): void
    {
        $values = MessageType::userAuthoredValues();

        sort($values);
        $this->assertSame(['file', 'image', 'text', 'voice'], $values);

        $this->assertTrue(MessageType::Text->isUserAuthored());
        $this->assertTrue(MessageType::Voice->isUserAuthored());
        $this->assertFalse(MessageType::System->isUserAuthored());
        $this->assertFalse(MessageType::Notification->isUserAuthored());
        $this->assertFalse(MessageType::TaskCard->isUserAuthored());
    }

    /**
     * @dataProvider privilegedTypes
     */
    public function test_send_rejects_forged_privileged_types(string $type): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $this->expectException(DomainException::class);
        $this->messages->send($user, $channel, 'Trying to forge a system card', ['type' => $type]);
    }

    public static function privilegedTypes(): array
    {
        return [
            'system' => ['system'],
            'notification' => ['notification'],
            'task_card' => ['task_card'],
        ];
    }

    public function test_send_rejects_unknown_type(): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $this->expectException(DomainException::class);
        $this->messages->send($user, $channel, 'Bogus', ['type' => 'totally_made_up']);
    }

    public function test_send_accepts_user_authored_type(): void
    {
        $user = User::factory()->create();
        $channel = $this->channelWithMember($user);

        $message = $this->messages->send($user, $channel, 'A normal note', ['type' => 'text']);
        $this->assertSame('text', $message->type);
    }
}
