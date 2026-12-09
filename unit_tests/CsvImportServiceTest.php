<?php

namespace VaultChat\UnitTests;

use App\Models\Department;
use App\Models\User;
use App\Services\Admin\CsvImportService;
use App\Support\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Tests#10: CSV bulk user import — happy path, per-row error reporting, header
// validation, and the configured row-count boundary (default 1000 rows).
class CsvImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private CsvImportService $csv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->csv = $this->app->make(CsvImportService::class);
    }

    private function writeCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'vc_csv_');
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_imports_valid_rows_and_reports_failures(): void
    {
        Department::factory()->create(['name' => 'Compliance']);

        $path = $this->writeCsv(implode("\n", [
            'username,display_name,department,role',
            'jdoe,Jane Doe,Compliance,member',
            'asmith,Alan Smith,Compliance,department_admin',
            'broken,No Department,Nonexistent,member',
        ]));

        $result = $this->csv->import($path);
        @unlink($path);

        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['imported']);
        $this->assertSame(1, $result['failed']);
        $this->assertCount(1, $result['errors']);

        $this->assertDatabaseHas('users', ['username' => 'jdoe', 'role' => 'member']);
        $this->assertDatabaseHas('users', ['username' => 'asmith', 'role' => 'department_admin']);
        $this->assertDatabaseMissing('users', ['username' => 'broken']);
    }

    public function test_missing_required_column_is_rejected(): void
    {
        $path = $this->writeCsv("username,display_name,role\njdoe,Jane Doe,member");

        try {
            $this->expectException(DomainException::class);
            $this->csv->import($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_row_limit_is_enforced(): void
    {
        Department::factory()->create(['name' => 'Ops']);
        $max = (int) config('vaultchat.limits.csv_import_rows');

        $rows = ['username,display_name,department,role'];
        for ($i = 0; $i < $max + 5; $i++) {
            $rows[] = "user{$i},User {$i},Ops,member";
        }
        $path = $this->writeCsv(implode("\n", $rows));

        $result = $this->csv->import($path);
        @unlink($path);

        // No more than the configured number of users may be created.
        $this->assertLessThanOrEqual($max, $result['imported']);
        $this->assertNotEmpty($result['errors']);
        $this->assertLessThanOrEqual($max, User::query()->where('username', 'like', 'user%')->count());
    }
}
