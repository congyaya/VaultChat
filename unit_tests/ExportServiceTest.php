<?php

namespace VaultChat\UnitTests;

use App\Models\Channel;
use App\Models\Department;
use App\Models\User;
use App\Services\Admin\ExportService;
use App\Services\Messaging\MessageService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Legal-hold export: produces a checksummed ZIP archive, enforces admin-only
// access, and scopes a Department Admin to their own department's channels
// (Sec#1 tenant isolation) while a Super Admin is unrestricted.
class ExportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ExportService $exports;
    private MessageService $messages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->exports = $this->app->make(ExportService::class);
        $this->messages = $this->app->make(MessageService::class);
    }

    private function seedChannel(Department $dept, User $author, string $body): Channel
    {
        $channel = Channel::factory()->create(['department_id' => $dept->id]);
        $channel->members()->attach($author->id, ['channel_role' => 'member']);
        $this->messages->send($author, $channel, $body);

        return $channel;
    }

    public function test_non_admin_cannot_export(): void
    {
        $member = User::factory()->create();

        $this->expectException(DomainException::class);
        $this->exports->run($member, []);
    }

    public function test_super_admin_export_produces_checksummed_archive(): void
    {
        $dept = Department::factory()->create();
        $author = User::factory()->create(['department_id' => $dept->id]);
        $channel = $this->seedChannel($dept, $author, 'Exportable message');
        $super = User::factory()->superAdmin()->create();

        $result = $this->exports->run($super, ['channel_id' => $channel->id]);
        $export = $result['export'];

        $this->assertSame('completed', $export->status);
        $this->assertSame(1, $export->message_count);
        $this->assertNotEmpty($export->checksum_sha256);
        $this->assertSame(64, strlen($export->checksum_sha256), 'SHA-256 hex digest is 64 chars.');

        $absolute = storage_path('app/'.$export->file_path);
        $this->assertFileExists($absolute);
        $this->assertSame($export->checksum_sha256, hash_file('sha256', $absolute));
        $this->assertNotEmpty($result['password']);
    }

    public function test_department_admin_export_excludes_other_departments(): void
    {
        $own = Department::factory()->create();
        $other = Department::factory()->create();

        $ownAuthor = User::factory()->create(['department_id' => $own->id]);
        $otherAuthor = User::factory()->create(['department_id' => $other->id]);

        $this->seedChannel($own, $ownAuthor, 'In-scope message');
        $this->seedChannel($other, $otherAuthor, 'Out-of-scope message');

        $deptAdmin = User::factory()->departmentAdmin()->create(['department_id' => $own->id]);

        // No channel filter: the dept admin should only ever see their own
        // department's single message, never the other department's.
        $result = $this->exports->run($deptAdmin, []);

        $this->assertSame(1, $result['export']->message_count);
    }
}
