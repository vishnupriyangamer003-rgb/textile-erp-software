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
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 30.3 — Company suspension & resumption.
 *
 * Reuses `x_business_profiles.operational_status = 'suspended'` as the single
 * status flag (no duplicate status column) and stamps metadata columns
 * (`suspended_at`, `suspended_reason`, `suspended_by`) on `companies`.
 */
class CompanyLifecycleService
{
    public const CONTROL_AREA = 'suspension';

    public function __construct(
        private readonly SuperAdminControlResolver $resolver,
    ) {}

    /**
     * @throws SuperAdminException
     */
    public function suspend(Company $company, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new SuperAdminException('A suspension reason is required.');
        }

        $profile = XBusinessProfile::query()->where('company_id', $company->id)->first();
        if ($profile?->operational_status === XBusinessProfile::STATUS_SUSPENDED && $company->suspended_at !== null) {
            throw new SuperAdminException("{$company->name} is already suspended.");
        }

        DB::transaction(function () use ($company, $profile, $actor, $reason, $ip): void {
            $beforeStatus = $profile?->operational_status ?? XBusinessProfile::STATUS_ACTIVE;

            XBusinessProfile::query()->updateOrCreate(
                ['company_id' => $company->id],
                [
                    'business_mode' => $profile?->business_mode ?? XBusinessProfile::MODE_STANDARD_MILL,
                    'operational_status' => XBusinessProfile::STATUS_SUSPENDED,
                    'allow_crud' => $profile?->allow_crud ?? true,
                    'min_bulk_order_qty' => $profile?->min_bulk_order_qty,
                    'require_pack_only_dispatch' => $profile?->require_pack_only_dispatch ?? false,
                    'require_partner_approval' => $profile?->require_partner_approval ?? false,
                    'updated_by' => $actor->id,
                ]
            );

            $company->forceFill([
                'suspended_at' => now(),
                'suspended_reason' => $reason,
                'suspended_by' => $actor->id,
            ])->save();

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => 'suspended',
                'before_state' => ['operational_status' => $beforeStatus],
                'after_state' => ['operational_status' => XBusinessProfile::STATUS_SUSPENDED],
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);
        });

        $this->resolver->forget($company->id);
    }

    /**
     * @throws SuperAdminException
     */
    public function unsuspend(Company $company, User $actor, string $reason, ?string $ip = null): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new SuperAdminException('A reason is required to unsuspend a company.');
        }

        $profile = XBusinessProfile::query()->where('company_id', $company->id)->first();
        $isSuspended = ($profile?->operational_status === XBusinessProfile::STATUS_SUSPENDED) || ($company->suspended_at !== null);

        if (! $isSuspended) {
            throw new SuperAdminException("{$company->name} is not currently suspended.");
        }

        DB::transaction(function () use ($company, $profile, $actor, $reason, $ip): void {
            XBusinessProfile::query()->updateOrCreate(
                ['company_id' => $company->id],
                [
                    'business_mode' => $profile?->business_mode ?? XBusinessProfile::MODE_STANDARD_MILL,
                    'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                    'allow_crud' => $profile?->allow_crud ?? true,
                    'min_bulk_order_qty' => $profile?->min_bulk_order_qty,
                    'require_pack_only_dispatch' => $profile?->require_pack_only_dispatch ?? false,
                    'require_partner_approval' => $profile?->require_partner_approval ?? false,
                    'updated_by' => $actor->id,
                ]
            );

            $company->forceFill([
                'suspended_at' => null,
                'suspended_reason' => null,
                'suspended_by' => null,
            ])->save();

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => 'resumed',
                'before_state' => ['operational_status' => XBusinessProfile::STATUS_SUSPENDED],
                'after_state' => ['operational_status' => XBusinessProfile::STATUS_ACTIVE],
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);
        });

        $this->resolver->forget($company->id);
    }
}
