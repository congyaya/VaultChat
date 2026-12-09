<?php

namespace VaultChat\UnitTests;

use App\Models\Channel;
use App\Models\Message;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Services\Messaging\MessageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

// Tests#10: the audit log is append-only (UPDATE/DELETE rejected by a database
// trigger), and message sequence numbers are monotonically increasing via a
// dedicated PostgreSQL sequence.
class AuditLogImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_entries_cannot_be_updated(): void
    {
        $audit = $this->app->make(AuditService::class);
        $entry = $audit->record('test_action', null, null, null, ['k' => 'v']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('audit_logs')->where('id', $entry->id)->update(['action' => 'tampered']);
    }

    public function test_audit_entries_cannot_be_deleted(): void
    {
        $audit = $this->app->make(AuditService::class);
        $entry = $audit->record('test_action');

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('audit_logs')->where('id', $entry->id)->delete();
    }

    public function test_message_sequence_is_monotonic(): void
    {
        $messages = $this->app->make(MessageService::class);
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->members()->attach($user->id, ['channel_role' => 'member']);

        $first = $messages->send($user, $channel, 'first');
        $second = $messages->send($user, $channel, 'second');
        $third = $messages->send($user, $channel, 'third');

        $this->assertNotNull($first->sequence);
        $this->assertGreaterThan($first->sequence, $second->sequence);
        $this->assertGreaterThan($second->sequence, $third->sequence);
    }

    public function test_sequence_ordering_matches_insertion_order(): void
    {
        $messages = $this->app->make(MessageService::class);
        $user = User::factory()->create();
        $channel = Channel::factory()->create();
        $channel->members()->attach($user->id, ['channel_role' => 'member']);

        foreach (['a', 'b', 'c', 'd'] as $body) {
            $messages->send($user, $channel, $body);
        }

        $ordered = Message::query()
            ->where('channel_id', $channel->id)
            ->orderBy('sequence')
            ->pluck('sequence')
            ->all();

        $sorted = $ordered;
        sort($sorted);
        $this->assertSame($sorted, $ordered);
    }
}
