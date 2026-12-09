<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for the legal-hold export endpoint: a Super Admin
// exports a channel and receives the documented contract (export id, status,
// SHA-256 checksum, one-time archive password). The export record is persisted.
class AdminExportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_a_legal_hold_export(): void
    {
        $super = User::factory()->superAdmin()->create();

        $dept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $author = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($channel, $author);
        Message::factory()->withBody('Message under hold')->create([
            'channel_id' => $channel->id,
            'sender_id' => $author->id,
        ]);

        $response = $this->actingAs($super, 'sanctum')
            ->postJson('/api/admin/exports', ['channel_id' => $channel->id])
            ->assertCreated()
            ->assertJsonPath('msg', 'Export created.')
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonStructure([
                'data' => ['export_id', 'status', 'message_count', 'checksum_sha256', 'archive_password'],
            ]);

        $this->assertNotEmpty($response->json('data.checksum_sha256'));
        $this->assertDatabaseHas('exports', [
            'id' => $response->json('data.export_id'),
            'requested_by' => $super->id,
            'status' => 'completed',
        ]);
    }
}
