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
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XUiTheme;
use App\Support\SuperAdmin\CompanyProvisionService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Phase 30.1 — One-step company provisioning endpoint.
 */
class ProvisionController extends Controller
{
    public function __construct(
        private readonly CompanyProvisionService $service,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'business_mode' => ['required', 'string', Rule::in(XBusinessProfile::MODES)],
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:191'],
            'admin_password' => ['nullable', 'string', 'min:8', 'max:200'],
            'plan_id' => ['nullable', 'integer', Rule::exists('x_subscription_plans', 'id')],
            'trial_days' => ['nullable', 'integer', 'min:1', 'max:90'],
            'theme_preset' => ['nullable', 'string', Rule::in(XUiTheme::PRESETS)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $result = $this->service->provision(
                $validated,
                $request->user(),
                $validated['reason'],
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withErrors(['name' => $e->getMessage()])->withInput($request->except('admin_password'));
        }

        return redirect()
            ->route('superadmin.studio.show', $result['company'])
            ->with('success', "Company {$result['company']->name} ({$result['company']->code}) provisioned with admin {$result['admin']->email}.")
            ->with('temp_password', [
                'name' => $result['admin']->name,
                'email' => $result['admin']->email,
                'password' => $result['temp_password'],
            ]);
    }
}
