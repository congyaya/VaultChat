<?php

namespace VaultChat\FeatureTests;

use App\Models\Block;
use App\Models\Department;
use App\Models\Template;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for the contacts/templates surface: block and
// unblock a contact (with persisted effect), and read the quick-template drawer.
class ContactApiTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $dept = Department::factory()->create();
        $this->actor = User::factory()->create(['department_id' => $dept->id]);
        $this->other = User::factory()->create(['department_id' => $dept->id]);
    }

    public function test_user_can_block_a_contact(): void
    {
        $this->actingAs($this->actor, 'sanctum')
            ->postJson('/api/contacts/block', ['blocked_id' => $this->other->id])
            ->assertCreated()
            ->assertJsonPath('msg', 'Contact blocked.');

        $this->assertDatabaseHas('blocks', [
            'blocker_id' => $this->actor->id,
            'blocked_id' => $this->other->id,
        ]);
    }

    public function test_user_can_unblock_a_contact(): void
    {
        Block::create([
            'blocker_id' => $this->actor->id,
            'blocked_id' => $this->other->id,
        ]);

        $this->actingAs($this->actor, 'sanctum')
            ->postJson('/api/contacts/unblock', ['blocked_id' => $this->other->id])
            ->assertOk()
            ->assertJsonPath('msg', 'Contact unblocked.');

        $this->assertDatabaseMissing('blocks', [
            'blocker_id' => $this->actor->id,
            'blocked_id' => $this->other->id,
        ]);
    }

    public function test_user_can_read_the_template_drawer(): void
    {
        Template::create([
            'department_id' => null,
            'title' => 'Compliance reminder',
            'body' => 'Please review the latest compliance policy.',
        ]);

        $this->actingAs($this->actor, 'sanctum')
            ->getJson('/api/templates')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Compliance reminder')
            ->assertJsonStructure(['data' => [['id', 'title', 'body']]]);
    }
}
