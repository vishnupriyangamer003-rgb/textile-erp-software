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
use App\Http\Controllers\SuperAdmin\Concerns\RedirectsToStudioTab;
use App\Models\Company;
use App\Models\SuperAdmin\XCompanyConnection;
use App\Support\SuperAdmin\CompanyConnectionService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Per-company manual database configuration (PLAN Phase 20.1).
 *
 * Both endpoints sit behind the `superadmin` route group (auth + EnsureSuperAdmin).
 * Saving only ever *stores* what the operator typed; the read-only test endpoint
 * only ever opens a connection and reads — no database is created or dropped.
 */
class CompanyConnectionController extends Controller
{
    use RedirectsToStudioTab;

    public function __construct(
        private readonly CompanyConnectionService $service,
    ) {}

    public function update(Request $request, Company $company): RedirectResponse
    {
        $sqlite = $request->input('driver') === XCompanyConnection::DRIVER_SQLITE;

        $validated = $request->validate([
            'driver' => ['required', 'string', Rule::in(XCompanyConnection::DRIVERS)],
            'host' => [$sqlite ? 'nullable' : 'required', 'string', 'max:191'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'database' => ['required', 'string', 'max:191'],
            'username' => [$sqlite ? 'nullable' : 'required', 'string', 'max:64'],
            'password' => ['nullable', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $validated['is_active'] = $request->boolean('is_active');

        try {
            $this->service->save($company, $validated, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "Database connection saved for {$company->name}. Press \"Test connection\" to verify it.");
    }

    public function test(Request $request, Company $company): RedirectResponse
    {
        $result = $this->service->test($company, $request->user(), $request->ip());

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
