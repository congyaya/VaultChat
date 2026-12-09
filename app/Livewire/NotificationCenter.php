<?php

namespace App\Livewire;

use App\Models\Notification;
use App\Services\Messaging\NotificationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

// Inline notification bell: unread count plus a dropdown of recent items
// (legal-hold notices, retention milestones, policy alerts).
class NotificationCenter extends Component
{
    public bool $open = false;

    public function toggle(): void
    {
        $this->open = ! $this->open;
    }

    public function markRead(int $id, NotificationService $notifications): void
    {
        $notification = Notification::where('user_id', Auth::id())->find($id);
        if ($notification !== null) {
            $notifications->markRead($notification);
        }
    }

    #[On('vaultchat:counters')]
    public function refresh(): void
    {
        // Re-render to update the unread badge.
    }

    public function render(NotificationService $notifications)
    {
        $items = Notification::query()
            ->where('user_id', Auth::id())
            ->latest()
            ->limit(20)
            ->get();

        return view('livewire.notification-center', [
            'items' => $items,
            'unread' => $notifications->unreadCount(Auth::user()),
        ]);
    }
}
