<?php

use App\Http\Middleware\EnforceTenantControls;
use App\Http\Middleware\ResolveTabAccount;
use App\Http\Middleware\SetCurrentCompany;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Spatie RBAC → 'permission:…' / 'role:…' route middleware (PLAN Phase 1).
        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);

        // Resolves per-tab account (vault), active company scope, and Super-Admin tenant controls.
        $middleware->web(append: [ResolveTabAccount::class, SetCurrentCompany::class, EnforceTenantControls::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
