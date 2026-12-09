<?php

namespace App\Http\Middleware;

use App\Support\JsonErrorResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Gate for the entire /api/admin/* surface: only Super Admins and Department
// Admins may pass. Per-action scoping (Super-Admin-only operations and
// department tenant isolation) is enforced in the controllers themselves.
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isAdmin()) {
            return JsonErrorResponder::make(403, 'Administrator access is required.');
        }

        return $next($request);
    }
}
