<?php

namespace App\Services\Compliance;

use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Message;
use App\Models\RetentionPolicy;
use App\Services\Audit\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Resolves effective retention windows and purges expired messages/attachments.
class RetentionService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly ComplianceNotificationService $compliance,
    ) {}

    /**
     * Effective retention in days for a channel; null means indefinite.
     */
    public function effectiveDays(Channel $channel): ?int
    {
        // Explicit per-channel indefinite override.
        if ($channel->retention_indefinite) {
            return null;
        }

        // Explicit per-channel day count.
        if ($channel->retention_days !== null) {
            return $channel->retention_days;
        }

        // Otherwise inherit the organization-wide default.
        $org = RetentionPolicy::query()->where('scope', 'organization')->first();

        return $org?->retention_days ?? (int) config('vaultchat.retention.default_days');
    }

    /**
     * Validate that a requested retention value is one of the allowed windows.
     */
    public function isAllowedDays(?int $days): bool
    {
        if ($days === null) {
            return true; // indefinite
        }

        return in_array($days, (array) config('vaultchat.retention.allowed_days'), true);
    }

    /**
     * Set the organization-wide default retention window. Null means indefinite.
     */
    public function setOrganizationDays(?int $days, ?int $actorId = null): RetentionPolicy
    {
        if (! $this->isAllowedDays($days)) {
            throw \App\Support\DomainException::unprocessable('Retention window is not one of the allowed values.');
        }

        $policy = RetentionPolicy::query()->firstOrNew(['scope' => 'organization']);
        $policy->retention_days = $days;
        $policy->updated_by = $actorId;
        $policy->save();

        $this->audit->record('retention_org_updated', $actorId, RetentionPolicy::class, $policy->id, [
            'retention_days' => $days,
        ]);

        // Route the org-wide change to every active user's notification center
        // (no single conversation context), matching the per-channel retention
        // notification UX (issue #3).
        $window = $days === null ? 'indefinite' : "{$days} days";
        $this->compliance->announceOrganization(
            'retention',
            'Organization retention window updated',
            "The organization-wide retention window is now {$window}.",
            $actorId,
        );

        return $policy;
    }

    /**
     * Override (or clear) the retention window for a single channel.
     */
    public function setChannelRetention(Channel $channel, ?int $days, bool $indefinite, ?int $actorId = null): Channel
    {
        if (! $indefinite && ! $this->isAllowedDays($days)) {
            throw \App\Support\DomainException::unprocessable('Retention window is not one of the allowed values.');
        }

        $channel->retention_indefinite = $indefinite;
        $channel->retention_days = $indefinite ? null : $days;
        $channel->save();

        $this->audit->record('retention_channel_updated', $actorId, Channel::class, $channel->id, [
            'retention_days' => $channel->retention_days,
            'indefinite' => $indefinite,
        ]);

        // Inline compliance notification: the retention window for this channel
        // changed; both participants see it in-thread and acknowledge it.
        $window = $indefinite ? 'indefinite' : ($channel->retention_days ? $channel->retention_days.' days' : 'organization default');
        $this->compliance->announce(
            $channel,
            'retention',
            'Retention window updated',
            "Message retention for this channel is now {$window}.",
            $actorId,
            ['retention_days' => $channel->retention_days, 'indefinite' => $indefinite],
        );

        return $channel->refresh();
    }

    /**
     * Purge messages whose age exceeds their channel's retention window.
     * Returns the number of purged messages. Deletes attachment files too.
     */
    public function purge(?int $actorId = null): int
    {
        $purged = 0;

        Channel::query()->chunkById(100, function ($channels) use (&$purged, $actorId) {
            foreach ($channels as $channel) {
                $days = $this->effectiveDays($channel);

                if ($days === null) {
                    continue; // indefinite retention -> never purge
                }

                $cutoff = now()->subDays($days);

                Message::query()
                    ->where('channel_id', $channel->id)
                    ->where('created_at', '<', $cutoff)
                    ->chunkById(200, function ($messages) use (&$purged, $actorId, $channel) {
                        foreach ($messages as $message) {
                            $this->deleteMessageWithAttachments($message);
                            $purged++;
                        }

                        $this->audit->record('retention_purge', $actorId, Channel::class, $channel->id, [
                            'channel' => $channel->name,
                            'batch_purged' => count($messages),
                        ]);
                    });
            }
        });

        return $purged;
    }

    private function deleteMessageWithAttachments(Message $message): void
    {
        DB::transaction(function () use ($message) {
            foreach ($message->attachments as $attachment) {
                $this->deleteAttachmentFile($attachment);
                $attachment->delete();
            }

            $message->delete();
        });
    }

    private function deleteAttachmentFile(Attachment $attachment): void
    {
        $disk = Storage::disk($attachment->disk);
        if ($disk->exists($attachment->path)) {
            $disk->delete($attachment->path);
        }
    }
}
