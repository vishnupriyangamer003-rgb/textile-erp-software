<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Strict security boundary: only users holding the `super-admin` role may
 * access or mutate platform customization / x_* control-plane routes.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasRole('super-admin')) {
            abort(403, 'Only Super-Admin users may access platform control settings.');
        }

        return $next($request);
    }
}
