<?php

namespace App\Http\Middleware;

use App\Services\Auth\PasswordPolicyService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Web counterpart of EnforcePasswordPolicy. When a session-authenticated user's
// password has expired (90 days), they are forced into a change-password-only
// flow before the workspace or any admin surface becomes reachable. The
// change-password page and logout are exempt so the user can remediate.
class EnforcePasswordPolicyWeb
{
    public function __construct(private readonly PasswordPolicyService $passwords) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? Auth::user();

        if ($user !== null
            && ! $request->routeIs('password.expired')
            && ! $request->routeIs('logout')
            && $this->passwords->isExpired($user)) {
            return redirect()->route('password.expired');
        }

        return $next($request);
    }
}
