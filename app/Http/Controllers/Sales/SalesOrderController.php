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
use App\Http\Requests\Sales\SalesOrderRequest;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Sales\SalesException;
use App\Support\Sales\SalesOrderService;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Sales order screens (PLAN Phase 8, doc §10.1).
 *
 * Quantity-only customer orders: no prices, rates, taxes or receivables. The
 * screen is a thin HTTP shell over {@see SalesOrderService} — lifecycle rules,
 * unit resolution and stock arithmetic all live in the service.
 */
class SalesOrderController extends Controller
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

        $orders = SalesOrder::query()
            ->forCompany($companyId)
            ->with(['customer', 'branch'])
            ->withCount('items')
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('so_number', 'like', $like)
                    ->orWhere('customer_po_no', 'like', $like)
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)));
            })
            ->when($status !== '' && in_array($status, SalesOrder::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('sales.orders.index', [
            'orders' => $orders,
            'term' => $term,
            'status' => $status,
            'statuses' => SalesOrder::STATUSES,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — sales orders belong to a company.');
        }

        return view('sales.orders.create', $this->formData());
    }

    public function store(SalesOrderRequest $request): RedirectResponse
    {
        try {
            $so = app(SalesOrderService::class)->create(
                $request->validated() + ['company_id' => $this->scope()->id()],
                $request->user(),
            );
        } catch (SalesException|InventoryException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $so)
            ->with('success', "Sales order {$so->so_number} created as draft.");
    }

    public function show(SalesOrder $salesOrder): View
    {
        $this->denyUnlessInScope($salesOrder);

        $salesOrder->load([
            'customer',
            'branch',
            'creator',
            'confirmer',
            'closer',
            'canceller',
            'items.product',
            'items.variant',
            'items.unit',
            'items.stockUnit',
            'items.allocations.product',
            'items.allocations.stockUnit',
            'items.allocations.godown',
            'items.allocations.location',
            'items.productionRequirements.stockUnit',
            'dispatches' => fn ($query) => $query->with(['poster', 'items'])->orderByDesc('id'),
            'productionRequirements.stockUnit',
        ]);

        $service = app(SalesOrderService::class);
        $availability = [];

        foreach ($salesOrder->items as $item) {
            $availability[$item->id] = $service->availabilityPreview(
                (int) $salesOrder->company_id,
                (int) $item->product_id,
                $item->product_variant_id,
            );
        }

        return view('sales.orders.show', [
            'so' => $salesOrder,
            'availability' => $availability,
            'godowns' => $this->godowns(),
        ]);
    }

    public function edit(SalesOrder $salesOrder): View|RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);

        if ($salesOrder->status !== SalesOrder::STATUS_DRAFT) {
            return redirect()
                ->route('sales.orders.show', $salesOrder)
                ->with('error', "Only draft sales orders can be edited (current status: {$salesOrder->status}).");
        }

        $salesOrder->load('items');

        return view('sales.orders.edit', $this->formData($salesOrder) + ['so' => $salesOrder]);
    }

    public function update(SalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);

        try {
            $so = app(SalesOrderService::class)->update($salesOrder, $request->validated(), $request->user());
        } catch (SalesException|InventoryException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $so)
            ->with('success', "Sales order {$so->so_number} updated.");
    }

    public function confirm(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);

        try {
            $so = app(SalesOrderService::class)->confirm($salesOrder, $request->user());
        } catch (SalesException|InventoryException|UnitConversionException $exception) {
            return redirect()
                ->route('sales.orders.show', $salesOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $so)
            ->with('success', "Sales order {$so->so_number} confirmed — stock can now be allocated.");
    }

    public function close(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);

        try {
            $so = app(SalesOrderService::class)->close($salesOrder, $request->user());
        } catch (SalesException|InventoryException|UnitConversionException $exception) {
            return redirect()
                ->route('sales.orders.show', $salesOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $so)
            ->with('success', "Sales order {$so->so_number} short-closed.");
    }

    public function cancel(Request $request, SalesOrder $salesOrder): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);

        try {
            $so = app(SalesOrderService::class)->cancel($salesOrder, $request->user());
        } catch (SalesException|InventoryException|UnitConversionException $exception) {
            return redirect()
                ->route('sales.orders.show', $salesOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.show', $so)
            ->with('success', "Sales order {$so->so_number} cancelled.");
    }

    public function destroy(SalesOrder $salesOrder): RedirectResponse
    {
        $this->denyUnlessInScope($salesOrder);

        $number = $salesOrder->so_number;

        try {
            app(SalesOrderService::class)->delete($salesOrder);
        } catch (SalesException|InventoryException $exception) {
            return redirect()
                ->route('sales.orders.show', $salesOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('sales.orders.index')
            ->with('success', "Sales order {$number} deleted.");
    }

    /**
     * Live `on_hand − reserved` preview, used by the order line builder and the
     * show screen. Nothing is written; the numbers come straight from stock.
     */
    public function availability(Request $request): JsonResponse
    {
        $companyId = (int) $this->scope()->id();

        $data = $request->validate([
            'product_id' => ['nullable', 'integer'],
            'product_variant_id' => ['nullable', 'integer'],
        ]);

        $productId = (int) ($data['product_id'] ?? 0);

        if ($productId <= 0) {
            return response()->json([
                'on_hand' => 0.0,
                'reserved' => 0.0,
                'available' => 0.0,
                'addresses' => [],
            ]);
        }

        $owns = Product::query()->where('id', $productId)->where('company_id', $companyId)->exists();
        abort_unless($owns, 404, 'That product does not belong to this company.');

        $variantId = isset($data['product_variant_id']) && $data['product_variant_id'] !== null
            ? (int) $data['product_variant_id']
            : null;

        return response()->json(
            app(SalesOrderService::class)->availabilityPreview($companyId, $productId, $variantId),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?SalesOrder $so = null): array
    {
        $companyId = $this->scope()->id();

        return [
            'so' => $so,
            'customers' => Customer::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()->forCompany($companyId)->where('is_active', true)->orderBy('sku')->get(['id', 'product_id', 'sku', 'name']),
            'units' => Unit::query()->with('category:id,code,name,is_convertible')->where('is_active', true)->orderBy('sort_order')->get(['id', 'unit_category_id', 'code', 'name', 'symbol']),
        ];
    }

    /** @return Collection<int, Godown> */
    private function godowns()
    {
        return Godown::query()
            ->forCompany($this->scope()->id())
            ->where('is_active', true)
            ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
            ->orderBy('code')
            ->get();
    }

    private function denyUnlessInScope(SalesOrder $salesOrder): void
    {
        abort_unless($salesOrder->company_id === $this->scope()->id(), 403, 'This sales order belongs to another company.');
    }
}
