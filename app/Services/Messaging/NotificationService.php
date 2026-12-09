<?php

namespace App\Services\Messaging;

use App\Models\Notification;
use App\Models\User;

// Inline conversation notifications (legal-hold, retention milestone, policy).
class NotificationService
{
    /**
     * Create a notification for a user, optionally anchored to a channel.
     */
    public function push(User $user, string $category, string $title, ?string $body = null, ?int $channelId = null): Notification
    {
        return Notification::create([
            'user_id' => $user->id,
            'channel_id' => $channelId,
            'category' => $category,
            'title' => $title,
            'body' => $body,
            'delivered_at' => now(),
        ]);
    }

    public function markRead(Notification $notification): void
    {
        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }
    }

    public function unreadCount(User $user): int
    {
        return Notification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();
    }
}
