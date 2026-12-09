<?php

namespace App\Services\Admin;

use App\Enums\RoleEnum;
use App\Models\Department;
use App\Models\User;
use App\Services\Auth\AccountService;
use App\Services\Auth\PasswordPolicyService;
use App\Support\DomainException;
use Illuminate\Support\Str;

// Batch user import from CSV. Columns: username, display_name, department, role.
// Validates row-by-row and reports per-row outcomes (partial success allowed).
class CsvImportService
{
    private const REQUIRED_COLUMNS = ['username', 'display_name', 'department', 'role'];

    public function __construct(private readonly AccountService $accounts) {}

    /**
     * @return array{
     *     total: int, imported: int, failed: int,
     *     errors: array<int, array{row: int, error: string}>,
     *     created: array<int, string>
     * }
     */
    public function import(string $absolutePath): array
    {
        if (! is_readable($absolutePath)) {
            throw DomainException::unprocessable('Uploaded CSV could not be read.');
        }

        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) {
            throw DomainException::unprocessable('Uploaded CSV could not be opened.');
        }

        $header = fgetcsv($handle);
        $this->assertHeader($header);

        $maxRows = (int) config('vaultchat.limits.csv_import_rows');
        $columnIndex = array_flip(array_map(fn ($h) => strtolower(trim((string) $h)), $header));

        $result = ['total' => 0, 'imported' => 0, 'failed' => 0, 'errors' => [], 'created' => []];
        $rowNumber = 1; // header consumed

        while (($row = fgetcsv($handle)) !== false) {
            $rowNumber++;

            // Skip blank lines.
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }

            $result['total']++;

            if ($result['total'] > $maxRows) {
                $result['failed']++;
                $result['errors'][] = ['row' => $rowNumber, 'error' => "Row limit of {$maxRows} exceeded; remaining rows skipped."];
                break;
            }

            try {
                $username = $this->cell($row, $columnIndex, 'username');
                $created = $this->accounts->create([
                    'username' => $username,
                    'display_name' => $this->cell($row, $columnIndex, 'display_name'),
                    'role' => $this->normalizeRole($this->cell($row, $columnIndex, 'role')),
                    'department_id' => $this->resolveDepartmentId($this->cell($row, $columnIndex, 'department')),
                    'password' => $this->generateCompliantPassword(),
                ]);

                $result['imported']++;
                $result['created'][] = $created->username;
            } catch (\Throwable $e) {
                $result['failed']++;
                $result['errors'][] = ['row' => $rowNumber, 'error' => $e->getMessage()];
            }
        }

        fclose($handle);

        return $result;
    }

    private function assertHeader(mixed $header): void
    {
        if (! is_array($header)) {
            throw DomainException::unprocessable('CSV is empty or malformed.');
        }

        $normalized = array_map(fn ($h) => strtolower(trim((string) $h)), $header);

        foreach (self::REQUIRED_COLUMNS as $column) {
            if (! in_array($column, $normalized, true)) {
                throw DomainException::unprocessable("CSV is missing required column: {$column}.");
            }
        }
    }

    private function cell(array $row, array $columnIndex, string $name): string
    {
        $idx = $columnIndex[$name] ?? null;
        $value = $idx !== null ? trim((string) ($row[$idx] ?? '')) : '';

        if ($value === '') {
            throw DomainException::unprocessable("Missing value for '{$name}'.");
        }

        return $value;
    }

    private function normalizeRole(string $role): string
    {
        $role = strtolower(str_replace([' ', '-'], '_', $role));

        if (! in_array($role, RoleEnum::values(), true)) {
            throw DomainException::unprocessable("Invalid role '{$role}'.");
        }

        return $role;
    }

    private function resolveDepartmentId(string $departmentName): ?int
    {
        $department = Department::query()->whereRaw('LOWER(name) = ?', [strtolower($departmentName)])->first();

        if ($department === null) {
            throw DomainException::unprocessable("Unknown department '{$departmentName}'.");
        }

        return $department->id;
    }

    /**
     * Generate a random password that satisfies the complexity policy.
     */
    private function generateCompliantPassword(): string
    {
        // Guaranteed to include all required character classes.
        return 'Aa1!'.Str::password(14, true, true, true, false);
    }
}
