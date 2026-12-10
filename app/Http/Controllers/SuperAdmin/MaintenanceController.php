<?php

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
