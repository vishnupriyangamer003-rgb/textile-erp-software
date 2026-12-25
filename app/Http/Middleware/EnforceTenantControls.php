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

use App\Models\SuperAdmin\XBusinessProfile;
use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces active company operational status (active / read_only_freeze / suspended)
 * and per-company module kill-switches configured in x_* Super-Admin tables.
 */
class EnforceTenantControls
{
    private const MODULE_PREFIXES = [
        'purchase.' => 'purchase',
        'quality.' => 'quality',
        'formulas.' => 'formulas',
        'bom.' => 'bom',
        'production.' => 'production',
        'sales.' => 'sales',
        'wip.' => 'wip',
        'reports.' => 'reports',
    ];

    /**
     * Phase 23 — non-GET routes that are READS, not writes, so they keep
     * working in display-only mode (CSV/PDF export, the two "nothing is
     * stored" previews, and personal notification read-state). Everything
     * else that is not a GET is refused — fail safe, so a new write route
     * is blocked until someone consciously adds it here.
     */
    private const READ_ONLY_POST_ROUTES = [
        'reports.export',
        'bom.explode',
        'formulas.versions.preview',
        'notifications.read',
        'notifications.read_all',
        // Session navigation, not data: picking the active company must keep
        // working so users can still move between scopes in display-only mode.
        'organisation.switch-company',
    ];

    public function __construct(
        private readonly CurrentCompany $currentCompany,
        private readonly SuperAdminControlResolver $resolver,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $routeName = (string) ($request->route()?->getName() ?? '');

        if ($this->isExempt($routeName)) {
            return $next($request);
        }

        $companyId = $this->currentCompany->id();
        if ($companyId === null) {
            return $next($request);
        }

        $status = $this->resolver->operationalStatus($companyId);

        if ($status === XBusinessProfile::STATUS_SUSPENDED) {
            abort(403, 'This company account is currently suspended by Super-Admin.');
        }

        if ($status === XBusinessProfile::STATUS_READ_ONLY_FREEZE
            && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
        ) {
            abort(403, 'This company is in Read-Only Freeze mode. Changes are temporarily locked.');
        }

        // Phase 23 — display/report-only mode. Every company user, including
        // Company Admin, is blocked from writing; Super-Admin is not (they are
        // the one who flips the switch). Reads, reports, print and CSV/PDF
        // export stay open via READ_ONLY_POST_ROUTES.
        if (! $this->resolver->isCrudAllowed($companyId)
            && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! in_array($routeName, self::READ_ONLY_POST_ROUTES, true)
            && ! $request->user()?->hasRole('super-admin')
        ) {
            abort(403, 'This company is in display-only mode — create, edit and delete are turned off by the platform administrator.');
        }

        foreach (self::MODULE_PREFIXES as $prefix => $moduleKey) {
            if (str_starts_with($routeName, $prefix) && ! $this->resolver->isModuleEnabled($companyId, $moduleKey)) {
                $label = config("superadmin.toggleable_modules.{$moduleKey}", ucfirst($moduleKey));
                $reason = $this->resolver->disabledReason($companyId, $moduleKey);
                $suffix = $reason ? " ({$reason})" : '';

                abort(403, "{$label} is currently disabled for this company by Super-Admin{$suffix}.");
            }
        }

        return $next($request);
    }

    private function isExempt(string $routeName): bool
    {
        return $routeName === ''
            || $routeName === 'home'
            || $routeName === 'dashboard'
            || $routeName === 'logout'
            || $routeName === 'login'
            || $routeName === 'company.switch'
            || str_starts_with($routeName, 'superadmin.')
            || str_starts_with($routeName, 'profile.')
            || str_starts_with($routeName, 'password.')
            || str_starts_with($routeName, 'verification.')
            // Phase 27 — leaving a "Login As" visit only closes the row and
            // restores the real Super-Admin session, so it must keep working
            // even in a frozen, display-only or suspended company: nobody may
            // ever be trapped inside someone else's login.
            || $routeName === 'impersonation.leave';
    }
}
