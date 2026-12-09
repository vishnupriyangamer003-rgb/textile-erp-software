<?php

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use App\Models\ProductionStageRejection;
use Illuminate\Http\RedirectResponse;

/**
 * Rejected / reworked / scrapped lots (PLAN Phase 10, §10.4
 * `wip.rejections.store`, §10.5 `wip.rejections.dispose`).
 *
 * The ROUTES exist from task 10.3 so the `wip.*` namespace is complete
 * and pinned by `AuthzMatrixTest`; the record + dispose forms land with
 * the rework loop. Until then the action refuses politely instead of
 * 500ing.
 */
class WipRejectionController extends Controller
{
    /** POST /wip/orders/{production_order}/rejections */
    public function store(ProductionOrder $productionOrder): RedirectResponse
    {
        return back()->with('error', 'The rejection workbench is not available yet.');
    }

    /** POST /wip/rejections/{production_stage_rejection}/dispose */
    public function dispose(ProductionStageRejection $productionStageRejection): RedirectResponse
    {
        return back()->with('error', 'The rejection workbench is not available yet.');
    }
}
