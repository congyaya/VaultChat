<?php

namespace App\Http\Middleware;

use App\Services\Auth\PasswordPolicyService;
use App\Support\JsonErrorResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Forces a password change when the current password has expired (90 days).
// The change-password endpoint itself is exempt so the user can remediate.
class EnforcePasswordPolicy
{
    public function __construct(private readonly PasswordPolicyService $passwords) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null
            && ! $request->is('api/auth/password')
            && ! $request->is('api/auth/logout')
            && $this->passwords->isExpired($user)) {
            return JsonErrorResponder::make(
                403,
                'Your password has expired. Please change it before continuing.'
            );
        }

        return $next($request);
    }
}
