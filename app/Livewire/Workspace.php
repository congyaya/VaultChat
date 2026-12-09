<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

// Single-page workspace shell. Composes the sidebar, conversation panel,
// notification center, search, and (for admins) the administration panel.
#[Layout('components.layouts.app')]
class Workspace extends Component
{
    // Which primary surface is showing: the conversations or the admin console.
    public string $panel = 'chat';

    public function setPanel(string $panel): void
    {
        $this->panel = in_array($panel, ['chat', 'admin'], true) ? $panel : 'chat';
    }

    public function logout()
    {
        $user = Auth::user();
        $user?->currentAccessToken()?->delete();

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();

        return $this->redirect(route('login'), navigate: true);
    }

    public function render()
    {
        return view('livewire.workspace', [
            'user' => Auth::user(),
        ]);
    }
}
