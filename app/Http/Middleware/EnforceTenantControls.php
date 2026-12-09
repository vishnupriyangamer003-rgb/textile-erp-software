<?php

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
            || str_starts_with($routeName, 'verification.');
    }
}
