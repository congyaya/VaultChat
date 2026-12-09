<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Services\Messaging\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $items = Notification::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->limit(100)
            ->get();

        return $this->ok([
            'unread' => $this->notifications->unreadCount($request->user()),
            'items' => $items->map(fn (Notification $n) => [
                'id' => $n->id,
                'category' => $n->category,
                'title' => $n->title,
                'body' => $n->body,
                'channel_id' => $n->channel_id,
                'read' => $n->read_at !== null,
                'delivered_at' => $n->delivered_at?->format('m/d/Y H:i'),
                'read_at' => $n->read_at?->format('m/d/Y H:i'),
            ]),
        ]);
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        if ($notification->user_id !== $request->user()->id) {
            abort(403, 'This notification does not belong to you.');
        }

        $this->notifications->markRead($notification);

        return $this->ok(null, 'Notification marked read.');
    }
}
