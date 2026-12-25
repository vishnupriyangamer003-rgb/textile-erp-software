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
use App\Support\SuperAdmin\CompanyLifecycleService;
use App\Support\SuperAdmin\CompanyOffboardService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 30.3/30.4 — Company suspension, resumption, and offboarding JSON export.
 */
class LifecycleController extends Controller
{
    use RedirectsToStudioTab;

    public function __construct(
        private readonly CompanyLifecycleService $lifecycle,
        private readonly CompanyOffboardService $offboard,
    ) {}

    public function suspend(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->lifecycle->suspend($company, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "{$company->name} has been suspended. Sign-ins and writes are blocked.");
    }

    public function unsuspend(Request $request, Company $company): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $this->lifecycle->unsuspend($company, $request->user(), $validated['reason'], $request->ip());
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $this->studioOrRoute($request, $company, 'superadmin.show')
            ->with('success', "{$company->name} has been unsuspended and restored to active status.");
    }

    public function export(Request $request, Company $company): StreamedResponse
    {
        $bundle = $this->offboard->export($company, $request->user(), $request->ip());
        $filename = sprintf('company-%d-offboard-%s.json', $company->id, now()->format('Y-m-d'));

        return response()->streamDownload(function () use ($bundle): void {
            echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, $filename, [
            'Content-Type' => 'application/json; charset=UTF-8',
        ]);
    }
}
