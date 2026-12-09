<?php

namespace VaultChat\FeatureTests;

use App\Models\Attachment;
use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

// Tenant-isolation coverage for attachment streaming: only a member of the
// owning channel may download a stored attachment. A non-member must be
// rejected before any file is served, even with a valid attachment id.
class AttachmentAccessTest extends TestCase
{
    use RefreshDatabase;

    private Attachment $attachment;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $dept = Department::factory()->create();
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $this->member = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($channel, $this->member);

        $message = Message::factory()->withBody('See attached')->create([
            'channel_id' => $channel->id,
            'sender_id' => $this->member->id,
            'type' => 'file',
        ]);

        Storage::disk('local')->put('attachments/report.txt', 'confidential payload');

        $this->attachment = Attachment::create([
            'message_id' => $message->id,
            'disk' => 'local',
            'path' => 'attachments/report.txt',
            'original_name' => 'report.txt',
            'mime_type' => 'text/plain',
            'kind' => 'file',
            'size_bytes' => 20,
        ]);
    }

    public function test_channel_member_can_download_attachment(): void
    {
        $this->actingAs($this->member, 'sanctum')
            ->get("/api/attachments/{$this->attachment->id}")
            ->assertOk();
    }

    public function test_non_member_cannot_download_attachment(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider, 'sanctum')
            ->getJson("/api/attachments/{$this->attachment->id}")
            ->assertForbidden();
    }
}
