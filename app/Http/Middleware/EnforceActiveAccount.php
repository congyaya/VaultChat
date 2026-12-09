<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Rejects requests from deactivated accounts and refreshes presence activity.
class EnforceActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            // Invalidate the session defensively.
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            // Abort rather than return a response object. The status (403) and
            // message are preserved for the API JSON contract via the central
            // exception renderer ({"code":403,"msg":...}). Aborting (instead of
            // returning a JsonResponse) is also what lets this guard block a
            // Livewire component update: the persistent-middleware pipeline only
            // halts the request on a thrown abort or a redirect, silently
            // discarding a plain returned response.
            abort(403, 'This account is deactivated.');
        }

        return $next($request);
    }
}
