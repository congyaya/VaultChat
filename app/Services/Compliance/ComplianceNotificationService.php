<?php

namespace App\Services\Compliance;

use App\Enums\MessageType;
use App\Models\Channel;
use App\Models\Message;
use App\Models\MessageRead;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use Illuminate\Support\Facades\DB;

// Emits compliance/legal-hold notifications from server-side events
// (legal-hold export, retention milestones, policy changes). Each event posts
// an inline notification-type message into the affected channel so it renders
// in-thread with delivered/read timestamps, and also pushes per-member
// dropdown notifications for the notification center.
class ComplianceNotificationService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * Announce a compliance event inside a channel. Returns the inline message.
     *
     * @param  array<string, mixed>  $extra  additional meta merged into the card
     */
    public function announce(
        Channel $channel,
        string $category,
        string $title,
        ?string $body = null,
        ?int $actorId = null,
        array $extra = [],
    ): Message {
        return DB::transaction(function () use ($channel, $category, $title, $body, $actorId, $extra) {
            $now = now();

            /** @var Message $message */
            $message = Message::create([
                'channel_id' => $channel->id,
                'sender_id' => $actorId,
                'type' => MessageType::Notification->value,
                'body_ciphertext' => null,
                'body_iv' => null,
                'body_length' => 0,
                'fingerprint' => hash('sha256', 'notification|'.$channel->id.'|'.$category.'|'.$now->valueOf()),
                'delivered_at' => $now,
                'meta' => array_merge([
                    'category' => $category,
                    'title' => $title,
                    'body' => $body,
                    'requires_acknowledgment' => true,
                ], $extra),
            ]);

            // Fan out delivery receipts so both participants see the inline card
            // and can each acknowledge it (read_at stays null until acknowledged).
            $members = $channel->members()->get();
            $rows = [];
            foreach ($members as $member) {
                $rows[] = [
                    'message_id' => $message->id,
                    'user_id' => $member->id,
                    'delivered_at' => $now,
                    'read_at' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                // Mirror into the notification center dropdown.
                $this->notifications->push($member, $category, $title, $body, $channel->id);
            }

            if ($rows !== []) {
                MessageRead::insert($rows);
            }

            return $message->refresh();
        });
    }

    /**
     * Announce an organization-wide compliance event that has no single
     * conversation context (org-wide retention change, sensitive-word / policy
     * change). Returns the number of recipients.
     *
     * Design note — why this intentionally differs from announce(): a per-channel
     * event has a thread to anchor an inline Notification message, so announce()
     * posts that shared card and tracks delivered/acknowledged state in
     * message_reads. An org-wide event has no such shared thread, so fanning a
     * card into every channel would be noise. Instead the event is routed to
     * every active user's notification center, and the per-user notification row
     * IS the delivered/acknowledged record: NotificationService::push() stamps
     * delivered_at on creation and markRead() stamps read_at on acknowledgment —
     * the same two-state (delivered, then acknowledged) model the inline card
     * expresses through message_reads. This per-user row is therefore the
     * deliberate org-wide equivalent of the shared inline receipt, not a lesser
     * one. ComplianceNotificationServiceTest proves an org-wide event reaches
     * every active user (and no inactive one) with that delivered tracking in
     * place.
     */
    public function announceOrganization(
        string $category,
        string $title,
        ?string $body = null,
        ?int $actorId = null,
    ): int {
        return DB::transaction(function () use ($category, $title, $body) {
            $recipients = User::query()->where('status', 'active')->get(['id']);

            foreach ($recipients as $recipient) {
                $this->notifications->push($recipient, $category, $title, $body, null);
            }

            return $recipients->count();
        });
    }
}
