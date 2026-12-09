<?php

namespace VaultChat\FeatureTests;

use App\Models\SensitiveWord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Direct success-path coverage for the Super-Admin sensitive-word dictionary:
// list, create, update, and delete. Each mutation asserts the response contract
// and the persisted dictionary state.
class AdminSensitiveWordApiTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->superAdmin()->create();
    }

    public function test_super_admin_lists_sensitive_words(): void
    {
        SensitiveWord::create([
            'pattern' => 'wire transfer',
            'category' => 'finance',
            'action' => 'flag',
        ]);

        $this->actingAs($this->super, 'sanctum')
            ->getJson('/api/admin/sensitive-words')
            ->assertOk()
            ->assertJsonPath('data.0.pattern', 'wire transfer')
            ->assertJsonStructure(['data' => [['id', 'pattern', 'category', 'action']]]);
    }

    public function test_super_admin_can_create_update_and_delete_a_sensitive_word(): void
    {
        // Create.
        $wordId = $this->actingAs($this->super, 'sanctum')
            ->postJson('/api/admin/sensitive-words', [
                'pattern' => 'forbidden phrase',
                'category' => 'policy',
                'action' => 'flag',
            ])
            ->assertCreated()
            ->assertJsonPath('msg', 'Sensitive word added.')
            ->assertJsonPath('data.action', 'flag')
            ->json('data.id');
        $this->assertDatabaseHas('sensitive_words', ['id' => $wordId, 'pattern' => 'forbidden phrase']);

        // Update.
        $this->actingAs($this->super, 'sanctum')
            ->putJson("/api/admin/sensitive-words/{$wordId}", ['action' => 'suppress'])
            ->assertOk()
            ->assertJsonPath('msg', 'Sensitive word updated.')
            ->assertJsonPath('data.action', 'suppress');
        $this->assertSame('suppress', SensitiveWord::find($wordId)->action);

        // Delete.
        $this->actingAs($this->super, 'sanctum')
            ->deleteJson("/api/admin/sensitive-words/{$wordId}")
            ->assertOk()
            ->assertJsonPath('msg', 'Sensitive word removed.');
        $this->assertDatabaseMissing('sensitive_words', ['id' => $wordId]);
    }
}
