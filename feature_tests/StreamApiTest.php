<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct coverage for the SSE endpoint GET /api/stream. The endpoint returns a
// long-lived StreamedResponse whose generator loops for up to 30 seconds; we
// therefore assert only that the connection opens with the documented streaming
// contract (200 + text/event-stream) and deliberately do NOT read the streamed
// body, which would block the harness for the full connection lifetime. The
// message-fan-out behaviour the stream shares is proven against the poll
// fallback in StreamPollTest.
class StreamApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_stream_opens_with_event_stream_headers(): void
    {
        $dept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $member = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($channel, $member);

        // Handling the request prepares the response (status + headers) without
        // sending the streamed body, so this returns immediately.
        $response = $this->actingAs($member, 'sanctum')
            ->get('/api/stream?last_id=0', ['Accept' => 'text/event-stream']);

        $response->assertOk();
        $this->assertStringContainsString(
            'text/event-stream',
            (string) $response->headers->get('Content-Type'),
        );
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }
}
