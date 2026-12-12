<?php

namespace App\Support\SuperAdmin;

use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XLoginPolicy;
use App\Models\SuperAdmin\XModuleToggle;
use App\Models\SuperAdmin\XRuleOverride;
use App\Models\SuperAdmin\XTenantLimit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only, cache-backed resolver for per-company Super-Admin controls.
 *
 * Returns safe defaults when a company has no x_* rows yet, so existing
 * companies and all non-Super-Admin tests run unchanged.
 */
class SuperAdminControlResolver
{
    /** @var array<int, array<string, mixed>> */
    private array $memory = [];

    /** @var array<int, array<string, int|bool|null>> */
    private array $loginPolicyMemory = [];

    /**
     * @return array{
     *     business_mode: string,
     *     operational_status: string,
     *     allow_crud: bool,
     *     min_bulk_order_qty: ?float,
     *     require_pack_only_dispatch: bool,
     *     require_partner_approval: bool,
     *     custom_labels: array<string, string>,
     *     modules: array<string, array{is_enabled: bool, disabled_reason: ?string}>,
     *     limits: array<string, mixed>,
     *     rules: array<string, mixed>,
     * }
     */
    public function forCompany(?int $companyId): array
    {
        $defaults = $this->defaults();

        if ($companyId === null || $companyId <= 0) {
            return $defaults;
        }

        if (isset($this->memory[$companyId])) {
            return $this->memory[$companyId];
        }

        $resolved = Cache::remember($this->cacheKey($companyId), now()->addMinutes(10), function () use ($companyId, $defaults): array {
            $connection = config('superadmin.connection');
            if (! Schema::connection($connection)->hasTable('x_business_profiles')) {
                return $defaults;
            }

            $profile = XBusinessProfile::query()->where('company_id', $companyId)->first();
            $toggles = XModuleToggle::query()->where('company_id', $companyId)->get()->keyBy('module_key');
            $limits = XTenantLimit::query()->where('company_id', $companyId)->first();
            $rules = XRuleOverride::query()->where('company_id', $companyId)->first();

            $modules = $defaults['modules'];
            foreach ($toggles as $key => $toggle) {
                if (isset($modules[$key])) {
                    $modules[$key] = [
                        'is_enabled' => (bool) $toggle->is_enabled,
                        'disabled_reason' => $toggle->disabled_reason,
                    ];
                }
            }

            return [
                'business_mode' => $profile?->business_mode ?? $defaults['business_mode'],
                'operational_status' => $profile?->operational_status ?? $defaults['operational_status'],
                'allow_crud' => $profile === null ? $defaults['allow_crud'] : (bool) $profile->allow_crud,
                'min_bulk_order_qty' => $profile?->min_bulk_order_qty !== null ? (float) $profile->min_bulk_order_qty : null,
                'require_pack_only_dispatch' => (bool) ($profile?->require_pack_only_dispatch ?? false),
                'require_partner_approval' => (bool) ($profile?->require_partner_approval ?? false),
                'custom_labels' => is_array($profile?->custom_labels) ? $profile->custom_labels : [],
                'modules' => $modules,
                'limits' => [
                    'max_users' => $limits?->max_users,
                    'max_branches' => $limits?->max_branches,
                    'max_godowns' => $limits?->max_godowns,
                    'max_products' => $limits?->max_products,
                    'max_attachment_mb' => $limits?->max_attachment_mb,
                    'max_daily_orders' => $limits?->max_daily_orders,
                    'allow_negative_stock_exception' => (bool) ($limits?->allow_negative_stock_exception ?? false),
                ],
                'rules' => [
                    'max_wastage_pct' => $rules?->max_wastage_pct !== null ? (float) $rules->max_wastage_pct : null,
                    'formula_precision' => $rules?->formula_precision,
                    'require_qc_before_issue' => (bool) ($rules?->require_qc_before_issue ?? false),
                    'strict_reservation_before_dispatch' => (bool) ($rules?->strict_reservation_before_dispatch ?? false),
                    'po_prefix' => $rules?->po_prefix,
                    'mo_prefix' => $rules?->mo_prefix,
                    'so_prefix' => $rules?->so_prefix,
                    'approval_qty_threshold' => $rules?->approval_qty_threshold !== null ? (float) $rules->approval_qty_threshold : null,
                ],
            ];
        });

        return $this->memory[$companyId] = $resolved;
    }

    public function operationalStatus(?int $companyId): string
    {
        return $this->forCompany($companyId)['operational_status'];
    }

    /**
     * Phase 23 — display/report-only mode. True (the default) means the
     * company may create, edit and delete; false hides those controls and
     * blocks every non-GET write for its users.
     */
    public function isCrudAllowed(?int $companyId): bool
    {
        return $this->forCompany($companyId)['allow_crud'];
    }

    public function isModuleEnabled(?int $companyId, string $moduleKey): bool
    {
        $modules = $this->forCompany($companyId)['modules'];

        return $modules[$moduleKey]['is_enabled'] ?? true;
    }

    public function disabledReason(?int $companyId, string $moduleKey): ?string
    {
        return $this->forCompany($companyId)['modules'][$moduleKey]['disabled_reason'] ?? null;
    }

    public function quotaLimit(?int $companyId, string $limitKey): ?int
    {
        $limit = $this->forCompany($companyId)['limits'][$limitKey] ?? null;

        return $limit === null ? null : (int) $limit;
    }

    /**
     * @throws SuperAdminException
     */
    public function assertWithinQuota(?int $companyId, string $limitKey, int $currentCount, string $resourceLabel): void
    {
        $limit = $this->quotaLimit($companyId, $limitKey);

        if ($limit !== null && $currentCount >= $limit) {
            throw new SuperAdminException(
                "Plan limit reached: this company is limited to {$limit} {$resourceLabel}(s). Ask your platform administrator to increase the quota."
            );
        }
    }

    /**
     * Phase 26.2 — per-company sign-in rules (PLAN §26).
     *
     * Same four graceful safe-default rules as {@see forCompany()}: a null or
     * non-positive company id, a missing `x_login_policies` table, or a company
     * with no row all return {@see XLoginPolicy::DEFAULTS}. The resolver never
     * writes — the row is materialised on the first save — so a login attempt
     * can never create a row as a side effect.
     *
     * @return array{
     *     password_min_length: int,
     *     password_expiry_days: ?int,
     *     lockout_attempts: int,
     *     lockout_minutes: int,
     *     session_minutes: int,
     *     allow_remember_me: bool,
     *     require_change_on_first_login: bool,
     * }
     */
    public function loginPolicy(?int $companyId): array
    {
        $defaults = XLoginPolicy::DEFAULTS;

        if ($companyId === null || $companyId <= 0) {
            return $defaults;
        }

        if (isset($this->loginPolicyMemory[$companyId])) {
            return $this->loginPolicyMemory[$companyId];
        }

        $resolved = Cache::remember($this->loginPolicyCacheKey($companyId), now()->addMinutes(10), function () use ($companyId, $defaults): array {
            // One round-trip on the normal path: the row query itself. This
            // resolver is read by the EnforceLoginPolicy middleware on EVERY
            // authenticated request, so `hasTable()` is only paid for when the
            // row query actually fails — and it is then used to tell "the table
            // has not been migrated yet" (safe defaults, safe to cache) apart
            // from a real database failure (rethrown, so a transient error can
            // never be cached as the truth for 10 minutes).
            try {
                $policy = XLoginPolicy::query()->where('company_id', $companyId)->first();
            } catch (QueryException $e) {
                if (Schema::connection(config('superadmin.connection'))->hasTable('x_login_policies')) {
                    throw $e;
                }

                return $defaults;
            }

            return $policy?->toPolicy() ?? $defaults;
        });

        return $this->loginPolicyMemory[$companyId] = $resolved;
    }

    public function forget(?int $companyId): void
    {
        if ($companyId === null) {
            return;
        }

        unset($this->memory[$companyId], $this->loginPolicyMemory[$companyId]);
        Cache::forget($this->cacheKey($companyId));
        Cache::forget($this->loginPolicyCacheKey($companyId));
    }

    private function cacheKey(int $companyId): string
    {
        return "superadmin.controls.company.{$companyId}";
    }

    private function loginPolicyCacheKey(int $companyId): string
    {
        return "superadmin.loginpolicy.company.{$companyId}";
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(): array
    {
        $modules = [];
        foreach (array_keys(config('superadmin.toggleable_modules', [])) as $key) {
            $modules[$key] = ['is_enabled' => true, 'disabled_reason' => null];
        }

        return [
            'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
            'operational_status' => XBusinessProfile::STATUS_ACTIVE,
            'allow_crud' => true,
            'min_bulk_order_qty' => null,
            'require_pack_only_dispatch' => false,
            'require_partner_approval' => false,
            'custom_labels' => [],
            'modules' => $modules,
            'limits' => [
                'max_users' => null,
                'max_branches' => null,
                'max_godowns' => null,
                'max_products' => null,
                'max_attachment_mb' => null,
                'max_daily_orders' => null,
                'allow_negative_stock_exception' => false,
            ],
            'rules' => [
                'max_wastage_pct' => null,
                'formula_precision' => null,
                'require_qc_before_issue' => false,
                'strict_reservation_before_dispatch' => false,
                'po_prefix' => null,
                'mo_prefix' => null,
                'so_prefix' => null,
                'approval_qty_threshold' => null,
            ],
        ];
    }
}
