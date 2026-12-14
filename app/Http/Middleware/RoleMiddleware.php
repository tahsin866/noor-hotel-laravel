<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('role:admin') or 'role:admin,moderator' (user needs any one of them).
 */
class RoleMiddleware
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! ($user->isSuperAdmin() || $user->hasRole(...$roles))) {
            abort(403, 'You do not have the required role.');
        }

        return $next($request);
    }
}
