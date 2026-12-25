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
use App\Support\SuperAdmin\MaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Super-Admin maintenance endpoints (PLAN Phase 20.2).
 *
 * Behind the `superadmin` route group (auth + EnsureSuperAdmin): a single POST
 * that wipes cached settings without touching sessions or queued work.
 */
class MaintenanceController extends Controller
{
    public function __construct(
        private readonly MaintenanceService $service,
    ) {}

    public function clearCache(Request $request): RedirectResponse
    {
        $cleared = $this->service->clearAllCaches($request->user(), $request->ip());

        return redirect()->route('superadmin.index')
            ->with(
                'success',
                "Cache cleared — {$cleared} company setting(s) refreshed and every resolver re-read from the database. ".
                'You are still signed in and no user session was ended.',
            );
    }
}
