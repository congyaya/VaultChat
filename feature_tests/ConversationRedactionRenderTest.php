<?php

namespace VaultChat\FeatureTests;

use App\Livewire\ConversationPanel;
use App\Models\Channel;
use App\Models\Department;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Cross-department redaction tokens must render as their OWN inline elements so
// an exact-text DOM locator can resolve to each one. The masking decision and
// the literal token text are unchanged; this only asserts the presentation wraps
// each token in a <span>, i.e. the body contains '>[redacted-email]<' and
// '>[redacted-phone]<'. Masking still applies because the viewer and sender are
// in different departments.
class ConversationRedactionRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_redaction_tokens_render_as_their_own_addressable_spans(): void
    {
        $viewerDept = Department::factory()->create();
        $senderDept = Department::factory()->create();

        $channel = Channel::factory()->create(['department_id' => $senderDept->id]);
        $viewer = User::factory()->create(['department_id' => $viewerDept->id]);
        $sender = User::factory()->create(['department_id' => $senderDept->id]);
        $this->joinChannel($channel, $viewer);
        $this->joinChannel($channel, $sender);

        Message::factory()
            ->withBody('My email is jane.doe@example.com and my desk line is 555-0142.')
            ->create([
                'channel_id' => $channel->id,
                'sender_id' => $sender->id,
                'type' => 'text',
            ]);

        $html = Livewire::actingAs($viewer)
            ->test(ConversationPanel::class)
            ->call('open', $channel->id)
            ->assertSee('[redacted-email]')
            ->assertSee('[redacted-phone]')
            ->html();

        // Each token is its own element: it sits directly inside a tag boundary.
        $this->assertStringContainsString('>[redacted-email]<', $html);
        $this->assertStringContainsString('>[redacted-phone]<', $html);

        // The original contact details never reach the rendered output.
        $this->assertStringNotContainsString('jane.doe@example.com', $html);
        $this->assertStringNotContainsString('555-0142', $html);
    }
}
