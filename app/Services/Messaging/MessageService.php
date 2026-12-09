<?php

namespace App\Services\Messaging;

use App\Enums\MessageType;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageRead;
use App\Models\RiskFlag;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Compliance\RiskScanService;
use App\Services\Security\EncryptionService;
use App\Support\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

// Core message pipeline: validate -> fingerprint/dedup -> risk scan -> encrypt
// -> persist (DB sequence) -> index -> fan-out delivery receipts.
class MessageService
{
    public function __construct(
        private readonly EncryptionService $encryption,
        private readonly RiskScanService $riskScanner,
        private readonly AuditService $audit,
    ) {}

    /**
     * Send a message into a channel.
     *
     * @param  array<string, mixed>  $options  type, dedup_key, meta
     */
    public function send(User $sender, Channel $channel, string $body, array $options = []): Message
    {
        $type = $options['type'] ?? MessageType::Text->value;

        // Defense-in-depth: the user-facing send() pipeline only ever produces
        // content messages. Privileged types (system, notification, task_card)
        // are emitted exclusively by server-side services via direct creation,
        // so any such type reaching here is a forgery attempt and is rejected.
        $typeEnum = MessageType::tryFrom($type);
        if ($typeEnum === null || ! $typeEnum->isUserAuthored()) {
            throw DomainException::unprocessable('Unsupported message type.');
        }

        $isText = $type === MessageType::Text->value;

        if ($isText) {
            $this->assertBodyLength($body);
        }

        // Block enforcement for direct conversations: a blocked sender cannot
        // deliver to the user who blocked them.
        $this->assertNotBlocked($sender, $channel);

        // Real-time risk scan on outbound text.
        $scan = $isText ? $this->riskScanner->scan($body) : ['matched' => false, 'suppress' => false, 'matches' => []];

        if ($scan['suppress']) {
            $this->recordRiskFlags($sender, null, $scan['matches']);
            throw DomainException::unprocessable(
                'Message blocked: it contains content prohibited by policy.'
            );
        }

        $dedupKey = (string) ($options['dedup_key'] ?? Str::uuid());
        $fingerprint = $this->fingerprint($channel->id, $sender->id, $dedupKey);

        // Deduplication: a resend with the same fingerprint returns the original.
        $existing = Message::query()->where('fingerprint', $fingerprint)->first();
        if ($existing !== null) {
            return $existing;
        }

        $encrypted = $this->encryption->encrypt($body);

        $message = DB::transaction(function () use ($sender, $channel, $body, $type, $encrypted, $fingerprint, $scan, $options) {
            /** @var Message $message */
            $message = Message::create([
                'channel_id' => $channel->id,
                'sender_id' => $sender->id,
                'type' => $type,
                'body_ciphertext' => $encrypted['ciphertext'],
                'body_iv' => $encrypted['iv'],
                'body_length' => mb_strlen($body),
                'fingerprint' => $fingerprint,
                'delivered_at' => now(),
                'risk_flagged' => $scan['matched'],
                'meta' => $options['meta'] ?? null,
            ]);

            // Maintain the full-text search index from the plaintext at write
            // time (bodies are encrypted at rest; the tsvector is the index).
            $this->indexSearchVector($message, $body);

            if ($scan['matched']) {
                $this->recordRiskFlags($sender, $message->id, $scan['matches']);
            }

            $this->fanOutDelivery($message, $channel, $sender);

            return $message;
        });

        return $message->refresh();
    }

    /**
     * Edit a message body within the allowed window.
     */
    public function edit(User $actor, Message $message, string $newBody): Message
    {
        if ($message->sender_id !== $actor->id) {
            throw DomainException::forbidden('You can only edit your own messages.');
        }
        if ($message->isDeleted()) {
            throw DomainException::unprocessable('A deleted message cannot be edited.');
        }
        if (! $message->isEditable()) {
            $window = (int) config('vaultchat.messages.edit_window_minutes');
            throw DomainException::unprocessable("Messages can only be edited within {$window} minutes of sending.");
        }

        $this->assertBodyLength($newBody);

        $scan = $this->riskScanner->scan($newBody);
        if ($scan['suppress']) {
            throw DomainException::unprocessable('Edit blocked: it contains content prohibited by policy.');
        }

        $encrypted = $this->encryption->encrypt($newBody);

        DB::transaction(function () use ($message, $encrypted, $newBody, $scan) {
            $message->forceFill([
                'body_ciphertext' => $encrypted['ciphertext'],
                'body_iv' => $encrypted['iv'],
                'body_length' => mb_strlen($newBody),
                'edited_at' => now(),
                'risk_flagged' => $scan['matched'],
            ])->save();

            $this->indexSearchVector($message, $newBody);
        });

        return $message->refresh();
    }

    /**
     * Soft-delete a message, leaving a tombstone marker.
     */
    public function delete(User $actor, Message $message): Message
    {
        // Deletion is permitted only for the original sender, or an admin whose
        // authority is scoped to the message's channel (a Department Admin over
        // their own department, or a Super Admin via Gate::before). A global
        // admin flag is NOT sufficient: an admin of an unrelated department, and
        // any non-member, must be rejected.
        $channel = $message->channel()->first();
        $isOwner = $message->sender_id === $actor->id;
        $isScopedAdmin = $channel !== null && Gate::forUser($actor)->allows('administer', $channel);

        if (! $isOwner && ! $isScopedAdmin) {
            throw DomainException::forbidden('You cannot delete this message.');
        }

        DB::transaction(function () use ($message, $actor) {
            $message->forceFill(['deleted_at' => now()])->save();

            // Clear the search index for tombstoned content.
            DB::statement('UPDATE messages SET search_vector = NULL WHERE id = ?', [$message->id]);

            $this->audit->record('message_deleted', $actor->id, Message::class, $message->id, [
                'channel_id' => $message->channel_id,
            ]);
        });

        return $message->refresh();
    }

    /**
     * Decrypt a message body for an authorized reader. Tombstoned messages
     * return the configured marker text.
     */
    public function decryptBody(Message $message): string
    {
        if ($message->isDeleted()) {
            return (string) config('vaultchat.messages.tombstone_text');
        }

        return $this->encryption->decrypt($message->body_ciphertext, $message->body_iv);
    }

    /**
     * Deterministic fingerprint used for deduplication of resends.
     */
    public function fingerprint(int $channelId, int $senderId, string $dedupKey): string
    {
        return hash('sha256', $channelId.'|'.$senderId.'|'.$dedupKey);
    }

    // ---- internals ---------------------------------------------------------

    private function assertBodyLength(string $body): void
    {
        $max = (int) config('vaultchat.limits.message_chars');
        if (mb_strlen($body) > $max) {
            throw DomainException::unprocessable("Message exceeds the {$max} character limit.");
        }
        if (trim($body) === '') {
            throw DomainException::unprocessable('Message body cannot be empty.');
        }
    }

    private function assertNotBlocked(User $sender, Channel $channel): void
    {
        if (! $channel->isDirect()) {
            return;
        }

        $otherIds = $channel->members()->where('users.id', '!=', $sender->id)->pluck('users.id');

        foreach ($otherIds as $otherId) {
            $blocked = DB::table('blocks')
                ->where('blocker_id', $otherId)
                ->where('blocked_id', $sender->id)
                ->exists();

            if ($blocked) {
                throw DomainException::forbidden('You cannot message this contact.');
            }
        }
    }

    private function indexSearchVector(Message $message, string $body): void
    {
        DB::statement(
            "UPDATE messages SET search_vector = to_tsvector('english', ?) WHERE id = ?",
            [$body, $message->id]
        );
    }

    /**
     * Create delivery/read receipts for every other channel member.
     */
    private function fanOutDelivery(Message $message, Channel $channel, User $sender): void
    {
        $memberIds = $channel->members()->pluck('users.id');
        $now = now();
        $rows = [];

        foreach ($memberIds as $memberId) {
            $rows[] = [
                'message_id' => $message->id,
                'user_id' => $memberId,
                // The sender has implicitly read their own message.
                'delivered_at' => $now,
                'read_at' => $memberId === $sender->id ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            MessageRead::insert($rows);
        }
    }

    /**
     * @param  array<int, array{term: string, category: string, action: string, word_id: int|null}>  $matches
     */
    private function recordRiskFlags(User $sender, ?int $messageId, array $matches): void
    {
        foreach ($matches as $match) {
            RiskFlag::create([
                'message_id' => $messageId,
                'sender_id' => $sender->id,
                'sensitive_word_id' => $match['word_id'],
                'matched_term' => $match['term'],
                'category' => $match['category'],
                'action' => $match['action'],
            ]);
        }

        if ($matches !== []) {
            $this->audit->record('risk_content_detected', $sender->id, Message::class, $messageId, [
                'categories' => array_values(array_unique(array_column($matches, 'category'))),
            ]);
        }
    }
}
