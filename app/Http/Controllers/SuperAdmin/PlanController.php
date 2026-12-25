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

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Support\SuperAdmin\CompanyPlanService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 28.4 — card "8. Plan, Trial & Usage".
 *
 * `update()` assigns a plan to one company (audited, reason required);
 * `storePlan()` maintains the global plan catalogue. Both are inside the
 * `superadmin` route group, so `EnsureSuperAdmin` is the gate.
 */
class PlanController extends Controller
{
    public function __construct(
        private readonly CompanyPlanService $service,
    ) {}

    public function update(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('x_subscription_plans', 'id')],
            'started_at' => ['nullable', 'date'],
            'trial_ends_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'notes' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->service->assign(
                $company,
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Plan updated for {$company->name}.");
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'plan_id' => ['nullable', 'integer'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'module_bundle' => ['nullable', 'array'],
            'module_bundle.*' => ['string', Rule::in(XSubscriptionPlan::MODULE_KEYS)],
            'limits' => ['nullable', 'array'],
            'limits.max_users' => ['nullable', 'integer', 'min:0'],
            'limits.max_branches' => ['nullable', 'integer', 'min:0'],
            'limits.max_godowns' => ['nullable', 'integer', 'min:0'],
            'limits.max_products' => ['nullable', 'integer', 'min:0'],
            'limits.max_attachment_mb' => ['nullable', 'integer', 'min:1'],
            'limits.max_daily_orders' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $enabled = array_map('strval', (array) $request->input('module_bundle', []));
        $bundle = [];
        foreach (XSubscriptionPlan::MODULE_KEYS as $key) {
            $bundle[$key] = in_array($key, $enabled, true);
        }

        try {
            $plan = $this->service->savePlan(
                array_merge($validated, [
                    'module_bundle' => $bundle,
                    'limits' => (array) $request->input('limits', []),
                    'is_active' => $request->boolean('is_active', true),
                ]),
                $request->user(),
                isset($validated['plan_id']) && $validated['plan_id'] !== null ? (int) $validated['plan_id'] : null,
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Plan {$plan->code} saved.");
    }

    public function extendTrial(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:90'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->extendTrial(
                $company,
                (int) $validated['days'],
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Trial extended by {$validated['days']} day(s) for {$company->name}.");
    }

    public function convertTrial(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->service->convertTrial(
                $company,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Trial converted to a paid subscription start for {$company->name}.");
    }
}
