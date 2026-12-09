<?php

namespace App\Livewire\Auth;

use App\Services\Auth\AuthenticationService;
use App\Services\Auth\PasswordPolicyService;
use App\Support\DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

// Full-page login. Delegates credential checks to the AuthenticationService so
// the same lockout / inactive-account rules apply as on the API.
#[Layout('components.layouts.app')]
class Login extends Component
{
    #[Validate('required|string')]
    public string $username = '';

    #[Validate('required|string')]
    public string $password = '';

    public function authenticate(AuthenticationService $auth, PasswordPolicyService $passwords)
    {
        $this->validate();

        try {
            $user = $auth->attempt($this->username, $this->password, request()->ip());
        } catch (DomainException $e) {
            throw ValidationException::withMessages([
                'username' => $e->getMessage(),
            ]);
        }

        Auth::login($user, remember: true);
        // Rotate the session id to thwart fixation. The session() helper resolves
        // the active store directly (equivalent to request()->session() once
        // StartSession has run) and keeps the flow testable in isolation.
        session()->regenerate();

        // An expired password must be rotated before the workspace is reachable.
        if ($passwords->isExpired($user)) {
            return $this->redirect(route('password.expired'), navigate: true);
        }

        return $this->redirect(route('workspace'), navigate: true);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
