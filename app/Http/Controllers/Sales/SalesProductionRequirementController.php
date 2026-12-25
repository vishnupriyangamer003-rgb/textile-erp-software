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

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Support\CurrentCompany;
use App\Support\Sales\SalesException;
use App\Support\Sales\SalesProductionRequirementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Production shortfall screens (PLAN Phase 8 → Phase 9 boundary).
 *
 * A requirement is a recorded snapshot of unfulfilled demand; Phase 9 binds a
 * production order to it through `production_order_id`.
 */
class SalesProductionRequirementController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(SalesOrder $salesOrder): View
    {
        $this->denyUnlessInScope($salesOrder);

        $salesOrder->load([
            'customer',
            'items.product',
            'items.variant',
            'items.stockUnit',
            'items.productionRequirements.stockUnit',
            'items.productionRequirements.requester',
        ]);

        return view('sales.orders.requirements', [
            'so' => $salesOrder,
        ]);
    }

    public function store(Request $request, SalesOrder $salesOrder, SalesOrderItem $salesOrderItem): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);
        $this->assertItemBelongs($salesOrder, $salesOrderItem);

        $data = $request->validate([
            'shortfall_quantity' => ['nullable', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $requirement = app(SalesProductionRequirementService::class)
                ->recordProductionRequirement($salesOrderItem, $data, $request->user());
        } catch (SalesException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $salesOrder)
            ->with('success', "Production requirement of {$requirement->shortfall_quantity} recorded for line {$salesOrderItem->line_no}.");
    }

    public function cancel(Request $request, SalesProductionRequirement $requirement): RedirectResponse
    {
        $this->denyUnlessInScope($requirement->salesOrder);

        try {
            app(SalesProductionRequirementService::class)->cancelProductionRequirement($requirement, $request->user());
        } catch (SalesException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $requirement->sales_order_id)
            ->with('success', 'Production requirement cancelled.');
    }

    private function denyUnlessInScope(?SalesOrder $salesOrder): void
    {
        abort_unless(
            $salesOrder !== null && $salesOrder->company_id === $this->scope()->id(),
            403,
            'This sales order belongs to another company.',
        );
    }

    private function assertItemBelongs(SalesOrder $salesOrder, SalesOrderItem $item): void
    {
        abort_unless(
            $item->sales_order_id === $salesOrder->id && $item->company_id === $salesOrder->company_id,
            404,
            'That line does not belong to this sales order.',
        );
    }
}
