<?php

namespace VaultChat\FeatureTests;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Object-level authorization for the notification center: the index returns
// only the caller's own notifications, and marking one read is rejected unless
// it belongs to the caller.
class NotificationAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Notification $ownerNotification;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->ownerNotification = Notification::create([
            'user_id' => $this->owner->id,
            'category' => 'policy',
            'title' => 'Policy updated',
            'body' => 'A policy changed.',
            'delivered_at' => now(),
        ]);
    }

    public function test_index_returns_only_callers_notifications(): void
    {
        $other = User::factory()->create();
        Notification::create([
            'user_id' => $other->id,
            'category' => 'policy',
            'title' => 'Not yours',
            'delivered_at' => now(),
        ]);

        $ids = $this->actingAs($this->owner, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->json('data.items.*.id');

        $this->assertSame([$this->ownerNotification->id], $ids);
    }

    public function test_cannot_mark_another_users_notification_read(): void
    {
        $attacker = User::factory()->create();

        $this->actingAs($attacker, 'sanctum')
            ->postJson("/api/notifications/{$this->ownerNotification->id}/read")
            ->assertForbidden();

        $this->assertNull($this->ownerNotification->fresh()->read_at);
    }

    public function test_owner_can_mark_own_notification_read(): void
    {
        $this->actingAs($this->owner, 'sanctum')
            ->postJson("/api/notifications/{$this->ownerNotification->id}/read")
            ->assertOk();

        $this->assertNotNull($this->ownerNotification->fresh()->read_at);
    }
}
