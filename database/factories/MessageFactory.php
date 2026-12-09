<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Services\Security\EncryptionService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        $body = $this->faker->sentence();
        $encrypted = app(EncryptionService::class)->encrypt($body);

        return [
            'channel_id' => Channel::factory(),
            'sender_id' => User::factory(),
            'type' => 'text',
            'body_ciphertext' => $encrypted['ciphertext'],
            'body_iv' => $encrypted['iv'],
            'body_length' => mb_strlen($body),
            'fingerprint' => hash('sha256', Str::uuid()->toString()),
            'delivered_at' => now(),
            'risk_flagged' => false,
        ];
    }

    /**
     * Persist a message carrying a specific plaintext body (encrypted on write).
     */
    public function withBody(string $body): static
    {
        return $this->state(function () use ($body) {
            $encrypted = app(EncryptionService::class)->encrypt($body);

            return [
                'body_ciphertext' => $encrypted['ciphertext'],
                'body_iv' => $encrypted['iv'],
                'body_length' => mb_strlen($body),
            ];
        });
    }
}
