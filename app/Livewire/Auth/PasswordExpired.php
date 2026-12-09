<?php

namespace App\Livewire\Auth;

use App\Services\Auth\AuthenticationService;
use App\Support\DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

// Forced password-change screen for the web/session path. A user whose password
// has expired (90 days) is redirected here by EnforcePasswordPolicyWeb and
// cannot reach the workspace or admin console until they rotate it. Mirrors the
// API change-password contract: verify the current password, then apply
// complexity / reuse / history rules via AuthenticationService::setPassword.
#[Layout('components.layouts.app')]
class PasswordExpired extends Component
{
    public string $current_password = '';

    public string $new_password = '';

    public string $new_password_confirmation = '';

    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'confirmed'],
        ];
    }

    public function updatePassword(AuthenticationService $auth)
    {
        $this->validate();

        $user = Auth::user();

        if (! Hash::check($this->current_password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Current password is incorrect.',
            ]);
        }

        try {
            $auth->setPassword($user, $this->new_password);
        } catch (DomainException $e) {
            throw ValidationException::withMessages([
                'new_password' => $e->getMessage(),
            ]);
        }

        // Password rotated; the expiry guard now passes and the workspace opens.
        return $this->redirect(route('workspace'), navigate: true);
    }

    public function render()
    {
        return view('livewire.auth.password-expired');
    }
}
