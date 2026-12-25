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

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Http\Requests\Production\ProductionOrderRequest;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderStage;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesProductionRequirement;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Production\ProductionException;
use App\Support\Production\ProductionOrderService;
use App\Support\Production\ProductionOutputService;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Manufacturing order screens (PLAN Phase 9, doc 11).
 *
 * Every state change goes through ProductionOrderService; this controller
 * only validates shape, enforces company scope and flashes the service's
 * plain-language errors instead of 500ing.
 */
class ProductionOrderController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $status = in_array($status, ProductionOrder::STATUSES, true) ? $status : '';

        $orders = ProductionOrder::query()
            ->where('company_id', $this->scope()->id())
            ->with(['product:id,code,name', 'stockUnit:id,code', 'department:id,code,name'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($term !== '', function ($query) use ($term) {
                $query->where(function ($query) use ($term) {
                    $query->where('order_number', 'like', "%{$term}%")
                        ->orWhereHas('product', function ($query) use ($term) {
                            $query->where('code', 'like', "%{$term}%")
                                ->orWhere('name', 'like', "%{$term}%");
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('production.orders.index', [
            'orders' => $orders,
            'term' => $term,
            'status' => $status,
            'statuses' => ProductionOrder::STATUSES,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first - production orders belong to a company.');
        }

        return view('production.orders.create', $this->formData());
    }

    public function store(ProductionOrderRequest $request): RedirectResponse
    {
        try {
            $order = app(ProductionOrderService::class)->create(
                $request->validated() + ['company_id' => $this->scope()->id()],
                $request->user(),
            );
        } catch (ProductionException|InventoryException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.show', $order)
            ->with('success', "Production order {$order->order_number} created as draft.");
    }

    public function show(ProductionOrder $productionOrder): View
    {
        $this->denyUnlessInScope($productionOrder);

        $productionOrder->load([
            'product:id,code,name',
            'variant:id,product_id,sku,name',
            'stockUnit:id,code,name',
            'department:id,code,name',
            'creator:id,name',
            'completer:id,name',
            'canceller:id,name',
            'stages' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            'stages.completedBy:id,name',
            'materialRequirements.product:id,code,name',
            'materialRequirements.unit:id,code',
            'materialRequirements.stockUnit:id,code',
            'issues.godown:id,code',
            'materialReturns.godown:id,code',
            'consumptionRecords',
            'outputs.godown:id,code',
            'outputs.location:id,code',
            'outputs.allocations.salesOrder:id,so_number',
            'links.salesOrder:id,so_number',
            'links.salesOrderItem:id,sales_order_id,line_no',
            'attachments',
        ]);

        $companyId = (int) $productionOrder->company_id;

        $boundRequirement = SalesProductionRequirement::query()
            ->where('production_order_id', $productionOrder->id)
            ->with(['salesOrder:id,so_number', 'salesOrderItem:id,line_no'])
            ->first();

        return view('production.orders.show', [
            'order' => $productionOrder,
            'preview' => app(ProductionOutputService::class)->allocationPreview($productionOrder),
            'boundRequirement' => $boundRequirement,
            'godowns' => Godown::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->with('locations:id,godown_id,code,name')
                ->orderBy('code')
                ->get(),
            'components' => Product::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function start(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        try {
            app(ProductionOrderService::class)->start($productionOrder, $request->user());
        } catch (ProductionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Production order {$productionOrder->order_number} started.");
    }

    public function completeStage(Request $request, ProductionOrder $productionOrder, ProductionOrderStage $productionOrderStage): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        try {
            app(ProductionOrderService::class)
                ->completeStage($productionOrder, $productionOrderStage, $request->user());
        } catch (ProductionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Stage {$productionOrderStage->name} marked completed.");
    }

    public function complete(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        try {
            app(ProductionOrderService::class)->complete($productionOrder, $request->user());
        } catch (ProductionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Production order {$productionOrder->order_number} completed.");
    }

    public function cancel(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        try {
            app(ProductionOrderService::class)->cancel($productionOrder, $request->user());
        } catch (ProductionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Production order {$productionOrder->order_number} cancelled.");
    }

    public function destroy(ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $number = $productionOrder->order_number;

        try {
            app(ProductionOrderService::class)->destroy($productionOrder);
        } catch (ProductionException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.index')
            ->with('success', "Production order {$number} deleted. The number is free again.");
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private function formData(): array
    {
        $companyId = $this->scope()->id();

        return [
            'products' => Product::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('code')
                ->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('sku')
                ->get(['id', 'product_id', 'sku', 'name']),
            'departments' => Department::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
            'units' => Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            // Confirmed sales orders feed the order-based claim builder: pick
            // the line, claim its unallocated remainder (doc 11.1).
            'salesOrders' => SalesOrder::query()
                ->where('company_id', $companyId)
                ->where('status', SalesOrder::STATUS_CONFIRMED)
                ->with(['customer:id,name', 'items:id,sales_order_id,line_no,product_id,ordered_quantity,stock_quantity,dispatched_stock_quantity,status'])
                ->orderByDesc('id')
                ->get(),
            'requirements' => SalesProductionRequirement::query()
                ->where('company_id', $companyId)
                ->where('status', SalesProductionRequirement::STATUS_PENDING)
                ->with(['salesOrder:id,so_number', 'salesOrderItem:id,line_no'])
                ->orderByDesc('id')
                ->get(),
        ];
    }

    private function denyUnlessInScope(?ProductionOrder $order): void
    {
        abort_unless(
            $order !== null && $order->company_id === $this->scope()->id(),
            403,
            'This production order belongs to another company.',
        );
    }
}
