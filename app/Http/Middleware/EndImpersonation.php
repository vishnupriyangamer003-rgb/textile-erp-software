<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Http\Middleware;

use App\Support\SuperAdmin\ImpersonationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 27.2 — owns the "Login As" state for the whole request.
 *
 * Runs FIRST in the `web` group, before `ResolveTabAccount`, because the
 * tab vault would otherwise see the `_eu` header of the real Super-Admin
 * and quietly switch the session back to them on the very next page load.
 *
 * While a visit is open it:
 *  - denies `/superadmin` and every `superadmin.*` route with a plain-English
 *    reason (the console is only reachable from your own session), which also
 *    covers every control-plane write;
 *  - exposes the snapshot to the banner and to `ResolveTabAccount` /
 *    `AuditLogger` through the `impersonationContext()` / `impersonating()`
 *    helpers, which read the session per request — deliberately NOT a
 *    `View::share()`, which would outlive the visit inside a long-lived
 *    process;
 *  - adds no cache headers of its own: `PreventBackHistory` already marks
 *    every authenticated response `no-store` for exactly this reason.
 *
 * Leaving is handled by `ImpersonationController::leave`, closing the row and
 * restoring the real identity; `AppServiceProvider` closes the same row from
 * the `Logout` event so a sign-out can never leave a visit dangling.
 */
class EndImpersonation
{
    public function __construct(private readonly ImpersonationService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        $context = $this->service->context($request);

        if ($context === null) {
            return $next($request);
        }

        if ($request->routeIs('superadmin.*') || str_starts_with($request->path(), 'superadmin')) {
            abort(403, 'You are inside a company login right now — leave the Login As view before opening the Super-Admin console.');
        }

        $request->attributes->set('erp_impersonation', $context);

        return $next($request);
    }
}
