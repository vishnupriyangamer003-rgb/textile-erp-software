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

use App\Models\Company;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XModuleToggle;
use App\Models\SuperAdmin\XRuleOverride;
use App\Models\SuperAdmin\XTenantLimit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Single transactional writer for all Super-Admin x_* tables.
 * Every mutation writes an immutable XControlAudit row and flushes the resolver cache.
 */
class SuperAdminControlService
{
    public function __construct(
        private readonly SuperAdminControlResolver $resolver,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBusinessProfile(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XBusinessProfile
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($company, $data, $actor, $reason, $ip): XBusinessProfile {
            $profile = XBusinessProfile::query()->firstOrNew(['company_id' => $company->id]);
            $before = $profile->exists ? $profile->only([
                'business_mode',
                'operational_status',
                'allow_crud',
                'min_bulk_order_qty',
                'require_pack_only_dispatch',
                'require_partner_approval',
                'notes',
            ]) : null;

            $profile->fill([
                'business_mode' => $data['business_mode'] ?? XBusinessProfile::MODE_STANDARD_MILL,
                'operational_status' => $data['operational_status'] ?? XBusinessProfile::STATUS_ACTIVE,
                'allow_crud' => (bool) ($data['allow_crud'] ?? true),
                'min_bulk_order_qty' => $data['min_bulk_order_qty'] ?? null,
                'require_pack_only_dispatch' => (bool) ($data['require_pack_only_dispatch'] ?? false),
                'require_partner_approval' => (bool) ($data['require_partner_approval'] ?? false),
                'notes' => $data['notes'] ?? null,
                'updated_by' => $actor->id,
            ]);
            $profile->save();

            $this->recordAudit($company->id, $actor->id, 'business_profile', $before === null ? 'created' : 'updated', $before, $profile->only([
                'business_mode',
                'operational_status',
                'allow_crud',
                'min_bulk_order_qty',
                'require_pack_only_dispatch',
                'require_partner_approval',
                'notes',
            ]), $reason, $ip);

            $this->resolver->forget($company->id);

            return $profile;
        });
    }

    /**
     * @param  array<string, array{is_enabled: bool, disabled_reason?: ?string}>  $toggles
     */
    public function updateModuleToggles(Company $company, array $toggles, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = $this->requireReason($reason);

        DB::transaction(function () use ($company, $toggles, $actor, $reason, $ip): void {
            $allowedKeys = array_keys(config('superadmin.toggleable_modules', []));
            $existing = XModuleToggle::query()->where('company_id', $company->id)->get()->keyBy('module_key');
            $before = [];
            $after = [];

            foreach ($allowedKeys as $key) {
                $row = $existing->get($key);
                $before[$key] = $row ? ['is_enabled' => (bool) $row->is_enabled, 'disabled_reason' => $row->disabled_reason] : ['is_enabled' => true, 'disabled_reason' => null];

                $input = $toggles[$key] ?? ['is_enabled' => true, 'disabled_reason' => null];
                $enabled = (bool) ($input['is_enabled'] ?? false);
                $disabledReason = $enabled ? null : ($input['disabled_reason'] ?? null);

                XModuleToggle::query()->updateOrCreate(
                    ['company_id' => $company->id, 'module_key' => $key],
                    [
                        'is_enabled' => $enabled,
                        'disabled_reason' => $disabledReason,
                        'updated_by' => $actor->id,
                    ]
                );

                $after[$key] = ['is_enabled' => $enabled, 'disabled_reason' => $disabledReason];
            }

            $this->recordAudit($company->id, $actor->id, 'module_toggles', 'updated', $before, $after, $reason, $ip);
            $this->resolver->forget($company->id);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTenantLimits(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XTenantLimit
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($company, $data, $actor, $reason, $ip): XTenantLimit {
            $limits = XTenantLimit::query()->firstOrNew(['company_id' => $company->id]);
            $keys = [
                'max_users',
                'max_branches',
                'max_godowns',
                'max_products',
                'max_attachment_mb',
                'max_daily_orders',
                'allow_negative_stock_exception',
            ];
            $before = $limits->exists ? $limits->only($keys) : null;

            $limits->fill([
                'max_users' => $this->nullablePositiveInt($data['max_users'] ?? null),
                'max_branches' => $this->nullablePositiveInt($data['max_branches'] ?? null),
                'max_godowns' => $this->nullablePositiveInt($data['max_godowns'] ?? null),
                'max_products' => $this->nullablePositiveInt($data['max_products'] ?? null),
                'max_attachment_mb' => $this->nullablePositiveInt($data['max_attachment_mb'] ?? null),
                'max_daily_orders' => $this->nullablePositiveInt($data['max_daily_orders'] ?? null),
                'allow_negative_stock_exception' => (bool) ($data['allow_negative_stock_exception'] ?? false),
                'updated_by' => $actor->id,
            ]);
            $limits->save();

            $this->recordAudit($company->id, $actor->id, 'tenant_limits', $before === null ? 'created' : 'updated', $before, $limits->only($keys), $reason, $ip);
            $this->resolver->forget($company->id);

            return $limits;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateRuleOverrides(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XRuleOverride
    {
        $reason = $this->requireReason($reason);

        return DB::transaction(function () use ($company, $data, $actor, $reason, $ip): XRuleOverride {
            $rules = XRuleOverride::query()->firstOrNew(['company_id' => $company->id]);
            $keys = [
                'max_wastage_pct',
                'formula_precision',
                'require_qc_before_issue',
                'strict_reservation_before_dispatch',
                'po_prefix',
                'mo_prefix',
                'so_prefix',
                'approval_qty_threshold',
            ];
            $before = $rules->exists ? $rules->only($keys) : null;

            $rules->fill([
                'max_wastage_pct' => $data['max_wastage_pct'] ?? null,
                'formula_precision' => $data['formula_precision'] ?? null,
                'require_qc_before_issue' => (bool) ($data['require_qc_before_issue'] ?? false),
                'strict_reservation_before_dispatch' => (bool) ($data['strict_reservation_before_dispatch'] ?? false),
                'po_prefix' => isset($data['po_prefix']) && trim((string) $data['po_prefix']) !== '' ? strtoupper(trim((string) $data['po_prefix'])) : null,
                'mo_prefix' => isset($data['mo_prefix']) && trim((string) $data['mo_prefix']) !== '' ? strtoupper(trim((string) $data['mo_prefix'])) : null,
                'so_prefix' => isset($data['so_prefix']) && trim((string) $data['so_prefix']) !== '' ? strtoupper(trim((string) $data['so_prefix'])) : null,
                'approval_qty_threshold' => $data['approval_qty_threshold'] ?? null,
                'updated_by' => $actor->id,
            ]);
            $rules->save();

            $this->recordAudit($company->id, $actor->id, 'rule_overrides', $before === null ? 'created' : 'updated', $before, $rules->only($keys), $reason, $ip);
            $this->resolver->forget($company->id);

            return $rules;
        });
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }

    private function requireReason(string $reason): string
    {
        $trimmed = trim($reason);
        if ($trimmed === '') {
            throw new SuperAdminException('A change reason is required for Super-Admin control updates.');
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function recordAudit(
        int $companyId,
        int $actorId,
        string $area,
        string $action,
        ?array $before,
        array $after,
        string $reason,
        ?string $ip,
    ): void {
        XControlAudit::query()->create([
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'control_area' => $area,
            'action' => $action,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => $reason,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
