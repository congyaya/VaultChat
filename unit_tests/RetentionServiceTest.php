<?php

namespace VaultChat\UnitTests;

use App\Models\Channel;
use App\Models\Message;
use App\Models\RetentionPolicy;
use App\Models\User;
use App\Services\Compliance\RetentionService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Retention window resolution and expiry purge against the real schema.
class RetentionServiceTest extends TestCase
{
    use RefreshDatabase;

    private RetentionService $retention;

    protected function setUp(): void
    {
        parent::setUp();
        $this->retention = $this->app->make(RetentionService::class);
    }

    public function test_indefinite_channel_has_null_effective_days(): void
    {
        $channel = Channel::factory()->create(['retention_indefinite' => true]);
        $this->assertNull($this->retention->effectiveDays($channel));
    }

    public function test_explicit_channel_days_take_precedence(): void
    {
        $channel = Channel::factory()->create(['retention_days' => 30, 'retention_indefinite' => false]);
        $this->assertSame(30, $this->retention->effectiveDays($channel));
    }

    public function test_channel_inherits_organization_default(): void
    {
        RetentionPolicy::query()->create(['scope' => 'organization', 'retention_days' => 90]);
        $channel = Channel::factory()->create(['retention_days' => null, 'retention_indefinite' => false]);

        $this->assertSame(90, $this->retention->effectiveDays($channel));
    }

    public function test_allowed_days_validation(): void
    {
        $this->assertTrue($this->retention->isAllowedDays(30));
        $this->assertTrue($this->retention->isAllowedDays(null));
        $this->assertFalse($this->retention->isAllowedDays(7));
    }

    public function test_set_organization_days_rejects_disallowed_value(): void
    {
        $this->expectException(DomainException::class);
        $this->retention->setOrganizationDays(7);
    }

    public function test_purge_removes_messages_older_than_window(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create(['retention_days' => 30, 'retention_indefinite' => false]);

        $old = Message::factory()->withBody('ancient')->create([
            'channel_id' => $channel->id,
            'sender_id' => $user->id,
            'created_at' => now()->subDays(40),
        ]);
        $fresh = Message::factory()->withBody('recent')->create([
            'channel_id' => $channel->id,
            'sender_id' => $user->id,
            'created_at' => now()->subDays(2),
        ]);

        $purged = $this->retention->purge();

        $this->assertGreaterThanOrEqual(1, $purged);
        $this->assertDatabaseMissing('messages', ['id' => $old->id]);
        $this->assertDatabaseHas('messages', ['id' => $fresh->id]);
    }

    public function test_indefinite_channel_is_never_purged(): void
    {
        $user = User::factory()->create();
        $channel = Channel::factory()->create(['retention_indefinite' => true]);

        $old = Message::factory()->withBody('ancient')->create([
            'channel_id' => $channel->id,
            'sender_id' => $user->id,
            'created_at' => now()->subDays(400),
        ]);

        $this->retention->purge();
        $this->assertDatabaseHas('messages', ['id' => $old->id]);
    }
}
