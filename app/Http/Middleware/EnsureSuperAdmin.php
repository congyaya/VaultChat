<?php

namespace App\Http\Middleware;

use App\Support\JsonErrorResponder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Restricts a route to Super Admins only. Used for organization-wide operations
// that a Department Admin must never perform: user lifecycle management, CSV
// import, department creation, organization retention, the sensitive-word
// dictionary, and retention purges.
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isSuperAdmin()) {
            return JsonErrorResponder::make(403, 'Super Administrator access is required.');
        }

        return $next($request);
    }
}
