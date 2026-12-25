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
use App\Models\Godown;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Sales\SalesAllocationService;
use App\Support\Sales\SalesException;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Stock allocation & release screens (PLAN Phase 8).
 *
 * Reservations only — every write goes through {@see SalesAllocationService}
 * and therefore through StockPostingService::reserve()/release().
 */
class SalesAllocationController extends Controller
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
            'items.allocations.godown',
            'items.allocations.location',
            'items.allocations.stockUnit',
            'items.allocations.allocator',
        ]);

        return view('sales.orders.allocations', [
            'so' => $salesOrder,
            'godowns' => Godown::query()
                ->forCompany($this->scope()->id())
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')
                ->get(),
        ]);
    }

    public function store(Request $request, SalesOrder $salesOrder, SalesOrderItem $salesOrderItem): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);
        $this->assertItemBelongs($salesOrder, $salesOrderItem);

        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'location_id' => ['nullable', 'integer'],
            'unit_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $allocation = app(SalesAllocationService::class)->allocate($salesOrderItem, $data, $request->user());
        } catch (SalesException|InventoryException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $salesOrder)
            ->with('success', "Reserved {$allocation->allocated_stock_quantity} {$allocation->stockUnit?->code} for line {$salesOrderItem->line_no}.");
    }

    public function release(Request $request, SalesAllocation $allocation): RedirectResponse
    {
        $this->denyUnlessInScope($allocation->salesOrder);

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'gt:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $released = app(SalesAllocationService::class)->release(
                $allocation,
                (float) $data['quantity'],
                $request->user(),
                $data['note'] ?? null,
            );
        } catch (SalesException|InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $allocation->sales_order_id)
            ->with('success', "Released {$released->released_stock_quantity} {$released->stockUnit?->code} back to available stock.");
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
