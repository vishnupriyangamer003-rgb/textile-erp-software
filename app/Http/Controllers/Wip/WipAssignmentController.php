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

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wip\WipAssignmentRequest;
use App\Models\ProductionOrder;
use App\Models\ProductionStageAssignment;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Http\RedirectResponse;

/**
 * Handing an order's stage to a department / operator (PLAN Phase 10,
 * §10.4 `wip.assignments.store`, §10.5 assignment form): ONE live
 * assignment per order stage — `updateOrCreate` on the unique
 * `production_order_stage_id`, so re-handing a stage UPDATES the single
 * row (pending → in_progress → blocked → completed) instead of piling up
 * history. Department falls back to the stage's snapshotted team when the
 * select is left empty (doc 12.2).
 */
class WipAssignmentController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    /** POST /wip/orders/{production_order}/assignments */
    public function store(WipAssignmentRequest $request, ProductionOrder $productionOrder): RedirectResponse
    {
        abort_unless(
            $productionOrder->company_id === $this->scope()->id(),
            403,
            'This production order belongs to another company.',
        );

        $data = $request->validated();
        $stage = $productionOrder->stages()->whereKey($data['stage_id'])->firstOrFail();

        $assignment = ProductionStageAssignment::updateOrCreate(
            ['production_order_stage_id' => (int) $stage->id],
            [
                'company_id' => (int) $productionOrder->company_id,
                'production_order_id' => (int) $productionOrder->id,
                'department_id' => ! empty($data['department_id'])
                    ? (int) $data['department_id']
                    : $stage->department_id,
                'assigned_to' => ! empty($data['assigned_to']) ? (int) $data['assigned_to'] : null,
                'status' => (string) $data['status'],
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
                'notes' => $data['notes'] ?? null,
            ],
        );

        $assignee = $assignment->assigned_to !== null ? User::query()->find($assignment->assigned_to) : null;

        return back()->with(
            'success',
            sprintf(
                '%s is now %s%s.',
                $stage->name,
                str_replace('_', ' ', $assignment->status),
                $assignee !== null ? ' — handed to '.$assignee->name : '',
            ),
        );
    }
}
