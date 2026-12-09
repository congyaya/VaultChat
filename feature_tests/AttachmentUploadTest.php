<?php

namespace VaultChat\FeatureTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Upload-authorization coverage for attachments — the write counterpart to the
// download coverage in AttachmentAccessTest. Attachments are uploaded through
// the message-send endpoint (multipart "attachment"), so the upload inherits the
// channel "post" ability: a channel member may attach a file, while a non-member
// is rejected before anything is persisted, even with a valid channel id.
class AttachmentUploadTest extends TestCase
{
    use RefreshDatabase;

    private Channel $channel;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        // The AttachmentService writes to the "attachments" disk.
        Storage::fake('attachments');

        $dept = Department::factory()->create();
        $this->channel = Channel::factory()->create(['department_id' => $dept->id]);
        $this->member = User::factory()->create(['department_id' => $dept->id]);
        $this->joinChannel($this->channel, $this->member);
    }

    public function test_channel_member_can_upload_an_attachment(): void
    {
        $file = UploadedFile::fake()->create('briefing.pdf', 16, 'application/pdf');

        $this->actingAs($this->member, 'sanctum')
            ->post('/api/messages', [
                'channel_id' => $this->channel->id,
                'body' => 'See attached briefing.',
                'attachment' => $file,
                'dedup_key' => 'feature-upload-allowed',
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertDatabaseHas('attachments', [
            'original_name' => 'briefing.pdf',
        ]);
    }

    public function test_non_member_cannot_upload_an_attachment(): void
    {
        $outsider = User::factory()->create();
        $file = UploadedFile::fake()->create('intrusion.pdf', 16, 'application/pdf');

        $this->actingAs($outsider, 'sanctum')
            ->post('/api/messages', [
                'channel_id' => $this->channel->id,
                'body' => 'Trying to attach.',
                'attachment' => $file,
                'dedup_key' => 'feature-upload-denied',
            ], ['Accept' => 'application/json'])
            ->assertForbidden();

        $this->assertDatabaseMissing('attachments', [
            'original_name' => 'intrusion.pdf',
        ]);
    }
}
