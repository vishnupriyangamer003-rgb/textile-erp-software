<?php

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use Illuminate\Http\RedirectResponse;

/**
 * Stage → stage / department → department moves, floor entries and
 * signed adjustments (PLAN Phase 10, §10.4 `wip.transfers.store`,
 * `wip.entries.store`, `wip.adjustments.store`).
 *
 * The ROUTES exist from task 10.3 so the `wip.*` namespace is complete
 * and pinned by `AuthzMatrixTest`; the forms with their live
 * `before → change → after` previews arrive with the movement screens.
 * Until then the action refuses politely instead of 500ing.
 */
class WipMovementController extends Controller
{
    /** POST /wip/orders/{production_order}/transfers */
    public function transfers(ProductionOrder $productionOrder): RedirectResponse
    {
        return back()->with('error', 'Movement screens are not available yet.');
    }

    /** POST /wip/orders/{production_order}/entries */
    public function entries(ProductionOrder $productionOrder): RedirectResponse
    {
        return back()->with('error', 'Movement screens are not available yet.');
    }

    /** POST /wip/orders/{production_order}/adjustments */
    public function adjustments(ProductionOrder $productionOrder): RedirectResponse
    {
        return back()->with('error', 'Movement screens are not available yet.');
    }
}
