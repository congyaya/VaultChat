<?php

namespace VaultChat\FeatureTests;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

// Direct success-path coverage for Super-Admin user management: list, create,
// deactivate, reactivate, and CSV batch import. Authorization boundaries are
// proven elsewhere; this suite asserts the success contracts and persisted
// effects.
class AdminUserApiTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->superAdmin()->create();
    }

    public function test_super_admin_lists_users(): void
    {
        $this->actingAs($this->super, 'sanctum')
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'username', 'display_name', 'role', 'status']]]);
    }

    public function test_super_admin_can_create_a_user(): void
    {
        $dept = Department::factory()->create();

        $response = $this->actingAs($this->super, 'sanctum')
            ->postJson('/api/admin/users', [
                'username' => 'new.analyst',
                'display_name' => 'New Analyst',
                'email' => 'new.analyst@example.test',
                'password' => 'Compliance!2026',
                'role' => 'member',
                'department_id' => $dept->id,
            ])
            ->assertCreated()
            ->assertJsonPath('msg', 'User created.')
            ->assertJsonPath('data.username', 'new.analyst');

        $this->assertDatabaseHas('users', [
            'id' => $response->json('data.id'),
            'username' => 'new.analyst',
            'status' => 'active',
        ]);
    }

    public function test_super_admin_can_deactivate_and_reactivate_a_user(): void
    {
        $target = User::factory()->create();

        $this->actingAs($this->super, 'sanctum')
            ->postJson("/api/admin/users/{$target->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.status', 'deactivated');
        $this->assertSame('deactivated', $target->fresh()->status);

        $this->actingAs($this->super, 'sanctum')
            ->postJson("/api/admin/users/{$target->id}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
        $this->assertSame('active', $target->fresh()->status);
    }

    public function test_super_admin_can_import_users_from_csv(): void
    {
        $dept = Department::factory()->create(['name' => 'Healthcare Operations']);

        $csv = "username,display_name,department,role\n"
            ."imported.user,Imported User,Healthcare Operations,member\n";
        $file = UploadedFile::fake()->createWithContent('import.csv', $csv);

        $this->actingAs($this->super, 'sanctum')
            ->postJson('/api/admin/users/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('msg', 'CSV import processed.')
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.failed', 0);

        $this->assertDatabaseHas('users', [
            'username' => 'imported.user',
            'department_id' => $dept->id,
        ]);
    }
}
