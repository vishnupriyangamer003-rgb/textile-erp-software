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
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\SuperAdmin\XUiTheme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Phase 30.1 — One-step company provisioning.
 *
 * Creates the company, its business profile, first admin login (temporary
 * password + forced change), optional Phase 28 plan/trial and optional Phase 29
 * starter UI theme inside ONE transaction with ONE `control_area = 'provisioning'`
 * audit row. Any failure rolls everything back — zero orphan rows.
 */
class CompanyProvisionService
{
    public const CONTROL_AREA = 'provisioning';

    public function __construct(
        private readonly SuperAdminControlResolver $controlResolver,
        private readonly CompanyPlanService $planService,
        private readonly SuperAdminUiThemeResolver $themeResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{company: Company, admin: User, temp_password: string}
     *
     * @throws SuperAdminException
     */
    public function provision(array $data, User $actor, string $reason, ?string $ip = null): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new SuperAdminException('A provisioning reason is required.');
        }

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new SuperAdminException('Company name is required.');
        }

        if (Company::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            throw new SuperAdminException("A company named \"{$name}\" already exists.");
        }

        $rawCode = strtoupper(trim((string) ($data['code'] ?? '')));
        $code = $rawCode !== '' ? $rawCode : $this->generateUniqueCode($name);

        if (Company::query()->where('code', $code)->exists()) {
            throw new SuperAdminException("Company code \"{$code}\" is already taken.");
        }

        $adminName = trim((string) ($data['admin_name'] ?? ''));
        $adminEmail = mb_strtolower(trim((string) ($data['admin_email'] ?? '')));
        if ($adminName === '' || $adminEmail === '') {
            throw new SuperAdminException('First admin name and email are required.');
        }

        if (User::query()->whereRaw('LOWER(email) = ?', [$adminEmail])->exists()) {
            throw new SuperAdminException("The email \"{$adminEmail}\" is already in use.");
        }

        $plainPassword = trim((string) ($data['admin_password'] ?? ''));
        if ($plainPassword === '') {
            $plainPassword = Str::password(16);
        }

        $businessMode = (string) ($data['business_mode'] ?? XBusinessProfile::MODE_STANDARD_MILL);
        if (! in_array($businessMode, XBusinessProfile::MODES, true)) {
            throw new SuperAdminException("Unsupported business mode \"{$businessMode}\".");
        }

        $planId = isset($data['plan_id']) && $data['plan_id'] !== '' ? (int) $data['plan_id'] : null;
        $trialDays = isset($data['trial_days']) && $data['trial_days'] !== '' ? (int) $data['trial_days'] : null;
        if ($trialDays !== null && ($trialDays < 1 || $trialDays > 90)) {
            throw new SuperAdminException('Trial duration must be between 1 and 90 days.');
        }

        $themePreset = isset($data['theme_preset']) && trim((string) $data['theme_preset']) !== ''
            ? trim((string) $data['theme_preset'])
            : null;
        if ($themePreset !== null && ! in_array($themePreset, XUiTheme::PRESETS, true)) {
            throw new SuperAdminException("Unsupported theme preset \"{$themePreset}\".");
        }

        $result = DB::transaction(function () use (
            $name,
            $code,
            $data,
            $businessMode,
            $adminName,
            $adminEmail,
            $plainPassword,
            $planId,
            $trialDays,
            $themePreset,
            $actor,
            $reason,
            $ip
        ): array {
            $company = Company::query()->create([
                'name' => $name,
                'code' => $code,
                'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? trim((string) $data['email']) : null,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
                'is_active' => true,
            ]);

            XBusinessProfile::query()->create([
                'company_id' => $company->id,
                'business_mode' => $businessMode,
                'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                'allow_crud' => true,
                'require_pack_only_dispatch' => false,
                'require_partner_approval' => false,
                'updated_by' => $actor->id,
            ]);

            $admin = new User;
            $admin->forceFill([
                'company_id' => $company->id,
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => Hash::make($plainPassword),
                'email_verified_at' => now(),
                'is_active' => true,
                'must_change_password' => true,
                'password_changed_at' => now(),
            ])->save();
            $admin->assignRole('admin');

            $assignedPlanCode = null;
            if ($planId !== null) {
                $plan = XSubscriptionPlan::query()->find($planId);
                if ($plan === null || ! $plan->is_active) {
                    throw new SuperAdminException('Selected subscription plan is missing or inactive.');
                }

                $this->planService->assign(
                    $company,
                    [
                        'plan_id' => $plan->id,
                        'started_at' => now(),
                        'trial_ends_at' => $trialDays !== null ? now()->addDays($trialDays) : null,
                    ],
                    $actor,
                    "Provisioned with plan {$plan->code}: {$reason}",
                    $ip,
                );
                $assignedPlanCode = $plan->code;
            }

            if ($themePreset !== null) {
                XUiTheme::query()->create([
                    'company_id' => $company->id,
                    'theme_preset' => $themePreset,
                    'density' => 'comfortable',
                    'default_theme' => 'system',
                    'sidebar_collapsed_default' => false,
                    'locale' => 'en',
                    'date_format' => 'd M Y',
                    'number_format' => '1,234.56',
                    'updated_by' => $actor->id,
                ]);
            }

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => 'provisioned',
                'before_state' => null,
                'after_state' => [
                    'company_code' => $company->code,
                    'company_name' => $company->name,
                    'business_mode' => $businessMode,
                    'admin_email' => $admin->email,
                    'plan' => $assignedPlanCode,
                    'trial_days' => $trialDays,
                    'theme_preset' => $themePreset,
                ],
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);

            return [
                'company' => $company,
                'admin' => $admin,
                'temp_password' => $plainPassword,
            ];
        });

        $this->controlResolver->forget($result['company']->id);
        $this->themeResolver->forget($result['company']->id);

        return $result;
    }

    private function generateUniqueCode(string $name): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name) ?: 'CO');
        $prefix = substr($base, 0, 6);
        $candidate = $prefix;
        $suffix = 1;

        while (Company::query()->where('code', $candidate)->exists()) {
            $candidate = substr($prefix, 0, 4).str_pad((string) $suffix, 2, '0', STR_PAD_LEFT);
            $suffix++;
        }

        return $candidate;
    }
}
