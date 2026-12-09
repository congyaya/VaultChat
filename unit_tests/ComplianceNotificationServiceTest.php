<?php

namespace VaultChat\UnitTests;

use App\Enums\MessageType;
use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Services\Compliance\ComplianceNotificationService;
use App\Services\Compliance\RetentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Feat#7: compliance / legal-hold events post an inline notification-type
// message into the affected channel, fan out delivery receipts to every member
// so both participants see it in-thread, and mirror into the dropdown center.
class ComplianceNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    private ComplianceNotificationService $compliance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->compliance = $this->app->make(ComplianceNotificationService::class);
    }

    private function channelWithMembers(User ...$users): Channel
    {
        $channel = Channel::factory()->create();
        foreach ($users as $u) {
            $channel->members()->attach($u->id, ['channel_role' => 'member']);
        }

        return $channel;
    }

    public function test_announce_creates_inline_notification_message(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $channel = $this->channelWithMembers($a, $b);

        $message = $this->compliance->announce(
            $channel,
            'legal_hold',
            'Legal-hold export created',
            'An export covering 12 message(s).',
            $a->id,
            ['export_id' => 99],
        );

        $this->assertSame(MessageType::Notification->value, $message->type);
        $this->assertNull($message->body_ciphertext, 'Notification cards carry no encrypted body.');
        $this->assertSame('legal_hold', $message->meta['category']);
        $this->assertSame('Legal-hold export created', $message->meta['title']);
        $this->assertTrue($message->meta['requires_acknowledgment']);
        $this->assertSame(99, $message->meta['export_id']);
        $this->assertNotNull($message->delivered_at);
    }

    public function test_announce_fans_out_unread_receipts_to_all_members(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $channel = $this->channelWithMembers($a, $b);

        $message = $this->compliance->announce($channel, 'retention', 'Retention window updated', null, $a->id);

        // One receipt per member, all delivered but unread (awaiting ack).
        $this->assertSame(2, DB::table('message_reads')->where('message_id', $message->id)->count());
        $this->assertSame(2, DB::table('message_reads')
            ->where('message_id', $message->id)
            ->whereNull('read_at')
            ->whereNotNull('delivered_at')
            ->count());
    }

    public function test_announce_mirrors_into_notification_center(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $channel = $this->channelWithMembers($a, $b);

        $this->compliance->announce($channel, 'policy', 'Policy milestone reached', null, $a->id);

        $this->assertDatabaseHas('notifications', ['user_id' => $a->id, 'category' => 'policy']);
        $this->assertDatabaseHas('notifications', ['user_id' => $b->id, 'category' => 'policy']);
    }

    public function test_setting_channel_retention_emits_compliance_notification(): void
    {
        $actor = User::factory()->superAdmin()->create();
        $member = User::factory()->create();
        $channel = $this->channelWithMembers($member);

        $allowed = (array) config('vaultchat.retention.allowed_days');
        $days = (int) reset($allowed);

        $this->app->make(RetentionService::class)
            ->setChannelRetention($channel, $days, false, $actor->id);

        $this->assertSame(1, Message::query()
            ->where('channel_id', $channel->id)
            ->where('type', MessageType::Notification->value)
            ->count());
    }

    public function test_announce_organization_reaches_every_active_user_with_delivery_tracking(): void
    {
        // Item 3: an org-wide compliance event has no shared thread to anchor an
        // inline card, so it is the per-user notification row that carries the
        // delivered/acknowledged state (the org-wide equivalent of the inline
        // card's message_reads). Assert every active user receives exactly one
        // such row, stamped delivered (delivered_at set) and not yet acknowledged
        // (read_at null), and that a deactivated user is excluded.
        $activeOne = User::factory()->create();
        $activeTwo = User::factory()->create();
        $inactive = User::factory()->deactivated()->create();

        $recipientCount = $this->compliance->announceOrganization(
            'retention',
            'Organization-wide retention policy updated',
            'The default retention window has changed.',
            $activeOne->id,
        );

        // Every active user (including any seeded by the framework) is covered,
        // and the reported count matches the active-user population.
        $activeUsers = User::query()->where('status', 'active')->count();
        $this->assertSame($activeUsers, $recipientCount);

        foreach ([$activeOne, $activeTwo] as $user) {
            $rows = DB::table('notifications')
                ->where('user_id', $user->id)
                ->where('category', 'retention')
                ->get();

            $this->assertCount(1, $rows, 'Each active user gets exactly one org-wide notification.');
            $this->assertNotNull($rows->first()->delivered_at, 'The org-wide notification is stamped delivered.');
            $this->assertNull($rows->first()->read_at, 'It stays unacknowledged until the user reads it.');
        }

        // A deactivated account is not an active recipient of org-wide events.
        $this->assertDatabaseMissing('notifications', [
            'user_id' => $inactive->id,
            'category' => 'retention',
        ]);
    }
}
