<?php

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use Illuminate\Http\RedirectResponse;

/**
 * Handing an order's stage to a department / operator (PLAN Phase 10,
 * §10.4 `wip.assignments.store`, §10.5 assignment form — one live
 * assignment per order stage, pending → in_progress → blocked →
 * completed).
 *
 * The ROUTE exists from task 10.3 so the `wip.*` namespace is complete
 * and pinned by `AuthzMatrixTest`; the form lands with the assignment
 * task. Until then the action refuses politely instead of 500ing.
 */
class WipAssignmentController extends Controller
{
    /** POST /wip/orders/{production_order}/assignments */
    public function store(ProductionOrder $productionOrder): RedirectResponse
    {
        return back()->with('error', 'Stage assignment is not available yet.');
    }
}
