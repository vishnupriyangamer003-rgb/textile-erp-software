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
use App\Models\User;
use App\Support\SuperAdmin\ImpersonationService;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Super-Admin "Login As" (PLAN Phase 27.2).
 *
 * `store` is inside the `EnsureSuperAdmin` group; `leave` deliberately is
 * NOT — while visiting a company login the operator is that company's user,
 * so the exit route must be reachable with the target's identity.
 *
 * Both funnel through `ImpersonationService` (rails + one transaction + one
 * `control_area = 'impersonation'` audit row each), so this controller only
 * validates, catches `SuperAdminException` and redirects.
 */
class ImpersonationController extends Controller
{
    public function __construct(
        private readonly ImpersonationService $service,
    ) {}

    public function store(Request $request, Company $company, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->service->start(
                $company,
                $user,
                $request->user(),
                $validated['reason'],
                $request->ip(),
                $request->userAgent(),
            );
        } catch (SuperAdminException $e) {
            return back()
                ->withInput($request->only('reason'))
                ->withErrors(['impersonation' => $e->getMessage()]);
        }

        return redirect()->route('dashboard')->with(
            'success',
            "You are now using the app as {$user->name} of {$company->name}. The banner at the top always shows it, and one click takes you back.",
        );
    }

    public function leave(Request $request): RedirectResponse
    {
        $reason = trim((string) $request->input('reason'));
        $actor = $this->service->leave($request, $reason === '' ? ImpersonationService::LEAVE_REASON : $reason);

        if ($actor === null) {
            return back()->with('info', 'There is no Login As view open.');
        }

        return redirect()->route('superadmin.index')->with(
            'success',
            "Welcome back, {$actor->name} — you are in your own Super-Admin session again.",
        );
    }
}
