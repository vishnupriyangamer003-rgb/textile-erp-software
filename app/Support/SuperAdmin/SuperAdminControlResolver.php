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

namespace App\Support\SuperAdmin;

use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XLoginPolicy;
use App\Models\SuperAdmin\XModuleToggle;
use App\Models\SuperAdmin\XProductControl;
use App\Models\SuperAdmin\XRuleOverride;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\SuperAdmin\XTenantLimit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
     *     modules: array<string, array{is_enabled: bool, disabled_reason: ?string, source?: string}>,
     *     limits: array<string, mixed>,
     *     rules: array<string, mixed>,
     *     plan: array{code: ?string, name: ?string, is_trial: bool, trial_ends_at: ?string, days_left: ?int, trial_expired: bool},
     *     manual_overrides: array{modules: list<string>, limits: list<string>},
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
                        'source' => 'manual',
                    ];
                }
            }

            $resolvedLimits = [
                'max_users' => $limits?->max_users,
                'max_branches' => $limits?->max_branches,
                'max_godowns' => $limits?->max_godowns,
                'max_products' => $limits?->max_products,
                'max_attachment_mb' => $limits?->max_attachment_mb,
                'max_daily_orders' => $limits?->max_daily_orders,
                'allow_negative_stock_exception' => (bool) ($limits?->allow_negative_stock_exception ?? false),
            ];

            $plan = $defaults['plan'];
            $manualOverrides = $defaults['manual_overrides'];
            $operationalStatus = $profile?->operational_status ?? $defaults['operational_status'];

            // Phase 28 — merge the assigned plan UNDER the manual controls:
            // a plan only fills what no x_module_toggles / x_tenant_limits row
            // has set, so it can never silently re-enable or re-quota
            // something a Super-Admin deliberately changed.
            //
            // ONE joined read (not hasTable + 2 model queries): this resolver
            // runs on every authenticated request, and the trace screens guard
            // their query budget. A missing table falls back to "no plan".
            try {
                $planRow = DB::connection($connection)->table('x_company_plans as cp')
                    ->join('x_subscription_plans as p', 'p.id', '=', 'cp.plan_id')
                    ->where('cp.company_id', $companyId)
                    ->first([
                        'cp.trial_ends_at',
                        'p.code',
                        'p.name',
                        'p.module_bundle',
                        'p.limits',
                    ]);
            } catch (QueryException $e) {
                if (Schema::connection($connection)->hasTable('x_company_plans')) {
                    throw $e;
                }

                $planRow = null;
            }

            if ($planRow !== null) {
                $bundle = is_string($planRow->module_bundle)
                    ? (array) json_decode($planRow->module_bundle, true)
                    : (array) $planRow->module_bundle;
                $planLimits = is_string($planRow->limits)
                    ? (array) json_decode($planRow->limits, true)
                    : (array) $planRow->limits;

                foreach (XSubscriptionPlan::MODULE_KEYS as $key) {
                    if (! array_key_exists($key, $bundle) || ! isset($modules[$key])) {
                        continue;
                    }

                    $enabled = (bool) $bundle[$key];
                    $toggle = $toggles->get($key);

                    if ($toggle === null) {
                        $modules[$key] = [
                            'is_enabled' => $enabled,
                            'disabled_reason' => $enabled ? null : "Not included in the {$planRow->name} plan.",
                            'source' => 'plan',
                        ];

                        continue;
                    }

                    if ((bool) $toggle->is_enabled !== $enabled) {
                        $manualOverrides['modules'][] = $key;
                    }
                }

                foreach (XSubscriptionPlan::LIMIT_KEYS as $key) {
                    if (! array_key_exists($key, $planLimits) || $planLimits[$key] === null || $planLimits[$key] === '') {
                        continue;
                    }

                    $quota = max(0, (int) $planLimits[$key]);
                    $manual = $limits?->{$key};

                    if ($manual === null) {
                        $resolvedLimits[$key] = $quota;
                    } elseif ((int) $manual !== $quota) {
                        $manualOverrides['limits'][] = $key;
                    }
                }

                $trialEndsAt = $planRow->trial_ends_at !== null ? Carbon::parse($planRow->trial_ends_at) : null;
                $trialExpired = $trialEndsAt !== null && $trialEndsAt->isPast();
                $daysLeft = $trialEndsAt !== null
                    ? (int) max(0, now()->startOfDay()->diffInDays($trialEndsAt->copy()->startOfDay(), false))
                    : null;

                // An expired trial lands on the EXISTING read-only-freeze
                // status (Phase 23/§6.2) so every write guard already in
                // place applies; it is computed, never written, so a plan
                // change can never corrupt the operator's chosen status.
                if ($trialExpired && $operationalStatus === XBusinessProfile::STATUS_ACTIVE) {
                    $operationalStatus = XBusinessProfile::STATUS_READ_ONLY_FREEZE;
                }

                $plan = [
                    'code' => (string) $planRow->code,
                    'name' => (string) $planRow->name,
                    'is_trial' => $trialEndsAt !== null,
                    'trial_ends_at' => $trialEndsAt?->toIso8601String(),
                    'days_left' => $daysLeft,
                    'trial_expired' => $trialExpired,
                ];
            }

            return [
                'business_mode' => $profile?->business_mode ?? $defaults['business_mode'],
                'operational_status' => $operationalStatus,
                'allow_crud' => $profile === null ? $defaults['allow_crud'] : (bool) $profile->allow_crud,
                'min_bulk_order_qty' => $profile?->min_bulk_order_qty !== null ? (float) $profile->min_bulk_order_qty : null,
                'require_pack_only_dispatch' => (bool) ($profile?->require_pack_only_dispatch ?? false),
                'require_partner_approval' => (bool) ($profile?->require_partner_approval ?? false),
                'custom_labels' => is_array($profile?->custom_labels) ? $profile->custom_labels : [],
                'modules' => $modules,
                'limits' => $resolvedLimits,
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
                'plan' => $plan,
                'manual_overrides' => $manualOverrides,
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
     * Phase 28.3 — this company's plan + trial in one read.
     *
     * `over_limit` lists the usage metrics that have already reached their
     * plan quota (advisory, like every counter — the real gate stays
     * {@see assertWithinQuota()}).
     *
     * @return array{
     *     plan: array<string, mixed>,
     *     trial_ends_at: ?string,
     *     days_left: ?int,
     *     is_trial: bool,
     *     over_limit: list<string>,
     * }
     */
    public function plan(?int $companyId): array
    {
        $controls = $this->forCompany($companyId);
        $plan = $controls['plan'];

        $overLimit = [];
        foreach (app(UsageMeterService::class)->snapshot($companyId, $controls['limits']) as $metric => $row) {
            if ($row['state'] === UsageMeterService::STATE_BLOCKED) {
                $overLimit[] = $metric;
            }
        }

        return [
            'plan' => $plan,
            'trial_ends_at' => $plan['trial_ends_at'],
            'days_left' => $plan['days_left'],
            'is_trial' => $plan['is_trial'],
            'over_limit' => $overLimit,
        ];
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

        unset($this->memory[$companyId], $this->loginPolicyMemory[$companyId], $this->productControlsMemory[$companyId]);
        Cache::forget($this->cacheKey($companyId));
        Cache::forget($this->loginPolicyCacheKey($companyId));
        Cache::forget($this->productControlsCacheKey($companyId));
    }

    /** @var array<int, array<string, mixed>> */
    private array $productControlsMemory = [];

    /**
     * @return array{
     *     allow_company_create: bool,
     *     allow_company_edit: bool,
     *     allow_company_delete: bool,
     *     allow_custom_products: bool,
     *     require_barcode: bool,
     *     require_category: bool,
     *     sku_prefix: ?string,
     * }
     */
    public function productControlsFor(?int $companyId): array
    {
        $defaults = [
            'allow_company_create' => true,
            'allow_company_edit' => true,
            'allow_company_delete' => true,
            'allow_custom_products' => true,
            'require_barcode' => false,
            'require_category' => false,
            'sku_prefix' => null,
        ];

        if ($companyId === null || $companyId <= 0) {
            return $defaults;
        }

        if (isset($this->productControlsMemory[$companyId])) {
            return $this->productControlsMemory[$companyId];
        }

        $resolved = Cache::remember($this->productControlsCacheKey($companyId), now()->addMinutes(10), function () use ($companyId, $defaults): array {
            $connection = config('superadmin.connection');
            if (! Schema::connection($connection)->hasTable('x_product_controls')) {
                return $defaults;
            }

            $row = XProductControl::query()->where('company_id', $companyId)->first();
            if ($row === null) {
                return $defaults;
            }

            return [
                'allow_company_create' => (bool) $row->allow_company_create,
                'allow_company_edit' => (bool) $row->allow_company_edit,
                'allow_company_delete' => (bool) $row->allow_company_delete,
                'allow_custom_products' => (bool) $row->allow_custom_products,
                'require_barcode' => (bool) $row->require_barcode,
                'require_category' => (bool) $row->require_category,
                'sku_prefix' => $row->sku_prefix,
            ];
        });

        return $this->productControlsMemory[$companyId] = $resolved;
    }

    private function productControlsCacheKey(int $companyId): string
    {
        return "superadmin.productcontrols.company.{$companyId}";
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
            'plan' => [
                'code' => null,
                'name' => null,
                'is_trial' => false,
                'trial_ends_at' => null,
                'days_left' => null,
                'trial_expired' => false,
            ],
            'manual_overrides' => [
                'modules' => [],
                'limits' => [],
            ],
        ];
    }
}
