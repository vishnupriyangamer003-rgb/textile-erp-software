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
use App\Models\SuperAdmin\XCompanyPlan;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase 28 — single writer for plans (PLAN 28.3/28.4).
 *
 * `savePlan()` maintains the global plan catalogue (Basic / Standard /
 * Enterprise …). `assign()` puts one company on a plan in ONE transaction with
 * ONE immutable `x_control_audits` row (`control_area = 'plan'`), then flushes
 * the resolver so the next request sees the merged bundle and quotas.
 *
 * A plan definition is global, so it is NOT audited through x_control_audits
 * (whose `company_id` is NOT NULL) — the company-level effect of a plan change
 * is what the audit trail records.
 */
class CompanyPlanService
{
    public const CONTROL_AREA = 'plan';

    public function __construct(private readonly SuperAdminControlResolver $resolver) {}

    /**
     * Create or update one plan. Unknown module/limit keys are dropped by
     * {@see XSubscriptionPlan::normalize()}, so a hand-built payload can never
     * smuggle keys the control plane does not understand.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SuperAdminException
     */
    public function savePlan(array $data, User $actor, ?int $planId = null): XSubscriptionPlan
    {
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));

        if ($code === '' || $name === '') {
            throw new SuperAdminException('A plan needs a code and a name.');
        }

        $bundle = (array) ($data['module_bundle'] ?? []);
        $limits = (array) ($data['limits'] ?? []);
        $normalized = XSubscriptionPlan::normalize($code, $bundle, $limits);

        $plan = $planId !== null
            ? XSubscriptionPlan::query()->find($planId)
            : XSubscriptionPlan::query()->firstOrNew(['code' => $normalized['code']]);

        if ($plan === null) {
            throw new SuperAdminException('That plan no longer exists.');
        }

        $conflict = XSubscriptionPlan::query()
            ->where('code', $normalized['code'])
            ->when($plan->exists, fn ($q) => $q->whereKeyNot($plan->getKey()))
            ->exists();

        if ($conflict) {
            throw new SuperAdminException("A plan with the code {$normalized['code']} already exists.");
        }

        $plan->fill([
            'code' => $normalized['code'],
            'name' => $name,
            'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                ? trim((string) $data['description'])
                : null,
            'module_bundle' => $normalized['module_bundle'],
            'limits' => $normalized['limits'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => max(0, (int) ($data['sort_order'] ?? 0)),
        ]);
        $plan->save();

        // A plan definition is shared by every company on it — flush each of
        // their resolver caches so the new bundle/quota applies immediately.
        if ($plan->wasRecentlyCreated || $plan->wasChanged()) {
            foreach (XCompanyPlan::query()->where('plan_id', $plan->id)->pluck('company_id') as $companyId) {
                $this->resolver->forget((int) $companyId);
            }
        }

        return $plan;
    }

    /**
     * Put one company on a plan (or refresh its trial dates).
     *
     * @param  array<string, mixed>  $data  plan_id, started_at, trial_ends_at, notes
     *
     * @throws SuperAdminException
     */
    public function assign(Company $company, array $data, User $actor, string $reason, ?string $ip = null): XCompanyPlan
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new SuperAdminException('A change reason is required to change a company plan.');
        }

        $plan = XSubscriptionPlan::query()->find((int) ($data['plan_id'] ?? 0));

        if ($plan === null) {
            throw new SuperAdminException('Pick a plan before saving.');
        }

        if (! $plan->is_active) {
            throw new SuperAdminException("The {$plan->name} plan is inactive — reactivate it in the catalogue before assigning it.");
        }

        $startedAt = $data['started_at'] ?? null;
        $trialEndsAt = $data['trial_ends_at'] ?? null;

        if ($trialEndsAt !== null && $startedAt !== null && $trialEndsAt <= $startedAt) {
            throw new SuperAdminException('The trial must end after it starts.');
        }

        return DB::transaction(function () use ($company, $plan, $startedAt, $trialEndsAt, $data, $actor, $reason, $ip): XCompanyPlan {
            $companyPlan = XCompanyPlan::query()->firstOrNew(['company_id' => $company->id]);
            $before = $companyPlan->exists ? [
                'plan' => XSubscriptionPlan::query()->find($companyPlan->plan_id)?->code,
                'started_at' => $companyPlan->started_at?->toDateTimeString(),
                'trial_ends_at' => $companyPlan->trial_ends_at?->toDateTimeString(),
                'notes' => $companyPlan->notes,
            ] : null;

            $companyPlan->fill([
                'company_id' => $company->id,
                'plan_id' => $plan->id,
                'started_at' => $startedAt ?? now(),
                'trial_ends_at' => $trialEndsAt,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== ''
                    ? trim((string) $data['notes'])
                    : null,
                'updated_by' => $actor->id,
            ]);
            $companyPlan->save();

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => $before === null ? 'plan.assigned' : 'plan.updated',
                'before_state' => $before,
                'after_state' => [
                    'plan' => $plan->code,
                    'started_at' => $companyPlan->started_at?->toDateTimeString(),
                    'trial_ends_at' => $companyPlan->trial_ends_at?->toDateTimeString(),
                    'notes' => $companyPlan->notes,
                ],
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);

            // The next request (and the usage panel) must see the new bundle.
            $this->resolver->forget($company->id);

            return $companyPlan;
        });
    }

    /**
     * Phase 30.2 — Push `trial_ends_at` forward by 1–90 days (never backward).
     *
     * @throws SuperAdminException
     */
    public function extendTrial(Company $company, int $days, User $actor, string $reason, ?string $ip = null): XCompanyPlan
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new SuperAdminException('A change reason is required to extend a trial.');
        }

        if ($days < 1 || $days > 90) {
            throw new SuperAdminException('Trial extension must be between 1 and 90 days.');
        }

        $companyPlan = XCompanyPlan::query()->where('company_id', $company->id)->first();
        if ($companyPlan === null || $companyPlan->trial_ends_at === null) {
            throw new SuperAdminException('This company does not have an active trial to extend.');
        }

        return DB::transaction(function () use ($company, $companyPlan, $days, $actor, $reason, $ip): XCompanyPlan {
            $beforeEnd = $companyPlan->trial_ends_at->copy();
            $base = $beforeEnd->isPast() ? now() : $beforeEnd;
            $newEnd = $base->copy()->addDays($days);

            // Safety guarantee: never move trial_ends_at backward.
            if ($newEnd->lessThanOrEqualTo($beforeEnd)) {
                $newEnd = $beforeEnd->copy()->addDays($days);
            }

            $companyPlan->forceFill([
                'trial_ends_at' => $newEnd,
                'updated_by' => $actor->id,
            ])->save();

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => 'trial_extended',
                'before_state' => ['trial_ends_at' => $beforeEnd->toDateTimeString()],
                'after_state' => [
                    'trial_ends_at' => $newEnd->toDateTimeString(),
                    'added_days' => $days,
                ],
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);

            $this->resolver->forget($company->id);

            return $companyPlan;
        });
    }

    /**
     * Phase 30.2 — Convert an active (non-expired) trial into a paid start.
     *
     * @throws SuperAdminException
     */
    public function convertTrial(Company $company, User $actor, string $reason, ?string $ip = null): XCompanyPlan
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new SuperAdminException('A change reason is required to convert a trial.');
        }

        $companyPlan = XCompanyPlan::query()->where('company_id', $company->id)->first();
        if ($companyPlan === null || $companyPlan->trial_ends_at === null) {
            throw new SuperAdminException('This company does not have an active trial to convert.');
        }

        if ($companyPlan->trialExpired()) {
            throw new SuperAdminException('This trial has already expired — re-assign a plan instead of converting.');
        }

        return DB::transaction(function () use ($company, $companyPlan, $actor, $reason, $ip): XCompanyPlan {
            $before = [
                'started_at' => $companyPlan->started_at?->toDateTimeString(),
                'trial_ends_at' => $companyPlan->trial_ends_at?->toDateTimeString(),
            ];

            $paidStart = now();

            $companyPlan->forceFill([
                'started_at' => $paidStart,
                'trial_ends_at' => null,
                'updated_by' => $actor->id,
            ])->save();

            XControlAudit::query()->create([
                'company_id' => $company->id,
                'actor_id' => $actor->id,
                'control_area' => self::CONTROL_AREA,
                'action' => 'trial_converted',
                'before_state' => $before,
                'after_state' => [
                    'started_at' => $paidStart->toDateTimeString(),
                    'trial_ends_at' => null,
                ],
                'reason' => $reason,
                'ip_address' => $ip,
                'created_at' => now(),
            ]);

            $this->resolver->forget($company->id);

            return $companyPlan;
        });
    }
}
