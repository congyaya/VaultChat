<?php

namespace VaultChat\FeatureTests;

use App\Livewire\Search;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Covers the search-result selection action. The blade button calls select()
// server-side instead of chaining $set after $dispatch in a wire:click JS
// expression (which throws "$set is not defined" in Livewire 3). Asserts the
// method dispatches channelSelected with the channel id and closes the popover.
class SearchSelectTest extends TestCase
{
    use RefreshDatabase;

    public function test_select_dispatches_channel_selected_and_closes_the_popover(): void
    {
        $user = User::factory()->create();
        $channelId = 42;

        Livewire::actingAs($user)
            ->test(Search::class)
            ->set('open', true)
            ->call('select', $channelId)
            ->assertSet('open', false)
            ->assertDispatched('channelSelected', channelId: $channelId);
    }
}
