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

use App\Http\Middleware\EndImpersonation;
use App\Http\Middleware\EnforceLoginPolicy;
use App\Http\Middleware\EnforceTenantControls;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\ResolveTabAccount;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetCurrentCompany;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trust reverse proxies (e.g. Render HTTPS terminator) so asset()/@vite()
        // detect X-Forwarded-Proto: https and never emit mixed-content http:// URLs.
        $middleware->trustProxies(at: '*');

        // Spatie RBAC → 'permission:…' / 'role:…' route middleware (PLAN Phase 1).
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);

        // Resolves per-tab account (vault), active company scope, and Super-Admin tenant controls.
        // EndImpersonation runs FIRST (PLAN Phase 27.2): while a "Login As" visit is open it owns the
        // session identity, so the tab vault must not be allowed to switch back to the real Super-Admin
        // and the console must be denied before any route is dispatched.
        // EnforceLoginPolicy runs LAST (PLAN Phase 26.3): by then the tab vault, company scope and
        // tenant controls have resolved the right identity, so it can apply the per-company session
        // window and the forced password-change gate to that identity.
        $middleware->web(append: [EndImpersonation::class, ResolveTabAccount::class, SetCurrentCompany::class, SetLocale::class, EnforceTenantControls::class, PreventBackHistory::class, SecurityHeaders::class, EnforceLoginPolicy::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Phase 24.1 — stale CSRF token (419) turns into a friendly redirect with flash
        // instead of a raw 419 Page Expired error page.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session expired while the page was open. Please refresh and try again.',
                ], 419);
            }

            $target = $request->user() ? url()->previous() : route('login');

            return redirect()->to($target)
                ->withInput($request->except(['password', 'password_confirmation', '_token']))
                ->with('error', 'Your session expired while the page was open. Please try again.');
        });
    })->create();
