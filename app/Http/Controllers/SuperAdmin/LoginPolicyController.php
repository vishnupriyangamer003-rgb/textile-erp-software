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
use App\Http\Requests\SuperAdmin\LoginPolicyRequest;
use App\Models\Company;
use App\Support\SuperAdmin\LoginPolicyService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;

/**
 * Phase 26.4 — card "7. Login & Session Policy" on the control panel.
 *
 * Only reachable inside the existing `superadmin` group behind
 * `EnsureSuperAdmin`, so a Company Admin can never move the rules that decide
 * how their own users sign in.
 */
class LoginPolicyController extends Controller
{
    public function __construct(private readonly LoginPolicyService $service) {}

    public function update(LoginPolicyRequest $request, Company $company): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $this->service->save(
                $company,
                $validated,
                $request->user(),
                (string) ($validated['reason'] ?? ''),
                $request->ip(),
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('superadmin.show', $company)
            ->with('success', "Login & session policy saved for {$company->name}.");
    }
}
