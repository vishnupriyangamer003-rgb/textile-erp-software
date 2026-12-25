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
use App\Http\Requests\Sales\DispatchRequest;
use App\Models\Branch;
use App\Models\Dispatch;
use App\Models\Godown;
use App\Models\InventoryPackage;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Sales\DispatchService;
use App\Support\Sales\SalesException;
use App\Support\SuperAdmin\SuperAdminDocumentTemplateResolver;
use App\Support\Units\PackageException;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dispatch screens (PLAN Phase 8, doc §10.1).
 *
 * A dispatch is staged as a draft and only moves stock when posted; posting
 * consumes the chosen allocation, releases it, issues the stock and refreshes
 * order progress — all inside {@see DispatchService}.
 */
class DispatchController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = $request->string('q')->trim()->toString();
        $status = $request->string('status')->trim()->toString();

        $dispatches = Dispatch::query()
            ->forCompany($companyId)
            ->with(['customer', 'salesOrder'])
            ->withCount('items')
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('dispatch_number', 'like', $like)
                    ->orWhere('delivery_reference', 'like', $like)
                    ->orWhere('vehicle_no', 'like', $like)
                    ->orWhereHas('salesOrder', fn ($sq) => $sq->where('so_number', 'like', $like))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)));
            })
            ->when($status !== '' && in_array($status, Dispatch::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('sales.dispatches.index', [
            'dispatches' => $dispatches,
            'term' => $term,
            'status' => $status,
            'statuses' => Dispatch::STATUSES,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — dispatches belong to a company.');
        }

        $companyId = $this->scope()->id();

        $orders = SalesOrder::query()
            ->forCompany($companyId)
            ->whereIn('status', [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED])
            ->with([
                'customer',
                'items.product',
                'items.variant',
                'items.unit',
                'items.stockUnit',
                'items.allocations.godown',
                'items.allocations.location',
            ])
            ->orderByDesc('id')
            ->get();

        $requested = (int) $request->query('sales_order_id', 0);
        $selectedId = $orders->firstWhere('id', $requested)?->id ?? $orders->first()?->id;

        return view('sales.dispatches.create', [
            'orders' => $orders,
            'selectedOrderId' => $selectedId,
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
            'godowns' => Godown::query()
                ->forCompany($companyId)
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')
                ->get(),
            'packages' => InventoryPackage::query()
                ->forCompany($companyId)
                ->where('status', InventoryPackage::STATUS_OPEN)
                ->orderBy('package_code')
                ->limit(500)
                ->get(['id', 'package_code', 'product_id', 'product_variant_id', 'godown_id', 'location_id', 'stock_unit_id', 'available_quantity']),
        ]);
    }

    public function store(DispatchRequest $request): RedirectResponse
    {
        try {
            $dispatch = app(DispatchService::class)->createDraft(
                $request->validated() + ['company_id' => $this->scope()->id()],
                $request->user(),
            );
        } catch (SalesException|InventoryException|UnitConversionException|PackageException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.dispatches.show', $dispatch)
            ->with('success', "Draft dispatch {$dispatch->dispatch_number} staged — review it, then post.");
    }

    public function show(Dispatch $dispatch): View
    {
        $this->denyUnlessInScope($dispatch);

        $dispatch->load([
            'customer',
            'branch',
            'salesOrder.customer',
            'dispatcher',
            'poster',
            'items.product',
            'items.variant',
            'items.unit',
            'items.stockUnit',
            'items.godown',
            'items.location',
            'items.salesAllocation',
            'items.inventoryPackage',
        ]);

        return view('sales.dispatches.show', ['dispatch' => $dispatch]);
    }

    /**
     * Phase 18 — 4-preset printable dispatch bill / challan (quantity-only).
     */
    public function print(Dispatch $dispatch): View
    {
        $this->denyUnlessInScope($dispatch);

        $dispatch->load([
            'customer',
            'branch',
            'salesOrder',
            'dispatcher',
            'poster',
            'items.product',
            'items.variant',
            'items.unit',
            'items.stockUnit',
            'items.godown',
            'items.location',
            'items.inventoryPackage',
        ]);

        return view('print.dispatch-bill', [
            'dispatch' => $dispatch,
            'tpl' => app(SuperAdminDocumentTemplateResolver::class)
                ->forCompany($dispatch->company_id, 'dispatch_bill'),
        ]);
    }

    public function post(Request $request, Dispatch $dispatch): RedirectResponse
    {
        $this->denyUnlessInScope($dispatch);

        try {
            $posted = app(DispatchService::class)->post($dispatch, $request->user());
        } catch (SalesException|InventoryException|UnitConversionException|PackageException $exception) {
            return redirect()
                ->route('sales.dispatches.show', $dispatch)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.dispatches.show', $posted)
            ->with('success', "Dispatch {$posted->dispatch_number} posted — stock issued and order progress updated.");
    }

    public function destroy(Dispatch $dispatch): RedirectResponse
    {
        $this->denyUnlessInScope($dispatch);

        $number = $dispatch->dispatch_number;

        try {
            app(DispatchService::class)->destroy($dispatch);
        } catch (SalesException|InventoryException|PackageException $exception) {
            return redirect()
                ->route('sales.dispatches.show', $dispatch)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.dispatches.index')
            ->with('success', "Draft dispatch {$number} deleted.");
    }

    private function denyUnlessInScope(Dispatch $dispatch): void
    {
        abort_unless($dispatch->company_id === $this->scope()->id(), 403, 'This dispatch belongs to another company.');
    }
}
