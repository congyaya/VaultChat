<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for member report submission. The admin triage
// side is covered in AdminReportApiTest.
class ReportApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_submit_a_report(): void
    {
        $dept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $reporter = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($channel, $reporter);

        $message = Message::factory()->withBody('Offending content')->create([
            'channel_id' => $channel->id,
            'sender_id' => $reporter->id,
        ]);

        $response = $this->actingAs($reporter, 'sanctum')
            ->postJson('/api/reports', [
                'category' => 'harassment',
                'description' => 'This message violates the harassment policy.',
                'channel_id' => $channel->id,
                'message_id' => $message->id,
            ])
            ->assertCreated()
            ->assertJsonPath('msg', 'Report submitted.')
            ->assertJsonPath('data.status', 'submitted');

        $this->assertDatabaseHas('reports', [
            'id' => $response->json('data.id'),
            'reporter_id' => $reporter->id,
            'category' => 'harassment',
            'status' => 'submitted',
        ]);
    }
}
