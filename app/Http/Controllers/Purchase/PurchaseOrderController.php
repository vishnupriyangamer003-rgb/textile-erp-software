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

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\PurchaseOrderRequest;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Purchase\PurchaseException;
use App\Support\Purchase\PurchaseOrderService;
use App\Support\SuperAdmin\SuperAdminDocumentTemplateResolver;
use App\Support\Units\PackageException;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Purchase Order CRUD and workflow transitions (PLAN Phase 5, doc §7.1–§7.2).
 */
class PurchaseOrderController extends Controller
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

        $orders = PurchaseOrder::query()
            ->forCompany($companyId)
            ->with(['supplier', 'branch'])
            ->withCount('items')
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('po_number', 'like', $like)
                    ->orWhere('reference', 'like', $like)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like)));
            })
            ->when($status !== '' && in_array($status, PurchaseOrder::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchase.orders.index', [
            'orders' => $orders,
            'term' => $term,
            'status' => $status,
            'statuses' => PurchaseOrder::STATUSES,
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — purchase orders belong to a company.');
        }

        return view('purchase.orders.create', $this->formData());
    }

    public function store(PurchaseOrderRequest $request): RedirectResponse
    {
        try {
            $po = app(PurchaseOrderService::class)->create(
                $request->validated() + ['company_id' => $this->scope()->id()],
                $request->user(),
            );
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.orders.show', $po)
            ->with('success', "Purchase order {$po->po_number} created.");
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $this->denyUnlessInScope($purchaseOrder);

        $purchaseOrder->load([
            'supplier',
            'branch',
            'creator',
            'submitter',
            'approver',
            'closer',
            'items.product',
            'items.variant',
            'items.unit',
            'items.targetGodown',
            'items.targetLocation',
            'items.targetDepartment',
            'goodsReceipts' => fn ($q) => $q->with(['supplier', 'receiver', 'poster'])->orderByDesc('id'),
        ]);

        return view('purchase.orders.show', ['po' => $purchaseOrder]);
    }

    /**
     * Phase 18 — 4-preset printable purchase order slip (quantity-only).
     */
    public function print(PurchaseOrder $purchaseOrder): View
    {
        $this->denyUnlessInScope($purchaseOrder);

        $purchaseOrder->load([
            'supplier',
            'branch',
            'items.product',
            'items.variant',
            'items.unit',
            'goodsReceipts',
        ]);

        return view('print.purchase-slip', [
            'purchaseOrder' => $purchaseOrder,
            'tpl' => app(SuperAdminDocumentTemplateResolver::class)
                ->forCompany($purchaseOrder->company_id, 'purchase_slip'),
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        if ($purchaseOrder->status !== PurchaseOrder::STATUS_DRAFT) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', "Only draft purchase orders can be edited (current status: {$purchaseOrder->status}).");
        }

        $purchaseOrder->load('items');

        return view('purchase.orders.edit', $this->formData($purchaseOrder));
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        try {
            $po = app(PurchaseOrderService::class)->update(
                $purchaseOrder,
                $request->validated(),
                $request->user(),
            );
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.orders.show', $po)
            ->with('success', "Purchase order {$po->po_number} updated.");
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        try {
            $po = app(PurchaseOrderService::class)->submit($purchaseOrder, $request->user());
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.orders.show', $po)
            ->with('success', "Purchase order {$po->po_number} submitted for approval.");
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        try {
            $po = app(PurchaseOrderService::class)->approve($purchaseOrder, $request->user());
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.orders.show', $po)
            ->with('success', "Purchase order {$po->po_number} approved.");
    }

    public function close(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        try {
            $po = app(PurchaseOrderService::class)->close($purchaseOrder, $request->user());
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.orders.show', $po)
            ->with('success', "Purchase order {$po->po_number} short-closed.");
    }

    public function cancel(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        try {
            $po = app(PurchaseOrderService::class)->cancel($purchaseOrder, $request->user());
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.orders.show', $po)
            ->with('success', "Purchase order {$po->po_number} cancelled.");
    }

    public function destroy(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->denyUnlessInScope($purchaseOrder);

        if ($purchaseOrder->status !== PurchaseOrder::STATUS_DRAFT) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', "Only draft purchase orders can be deleted (current status: {$purchaseOrder->status}).");
        }

        if ($purchaseOrder->hasChildren()) {
            return redirect()
                ->route('purchase.orders.show', $purchaseOrder)
                ->with('error', "Purchase order {$purchaseOrder->po_number} has goods receipts and cannot be deleted.");
        }

        $number = $purchaseOrder->po_number;
        $purchaseOrder->delete();

        return redirect()
            ->route('purchase.orders.index')
            ->with('success', "Purchase order {$number} deleted.");
    }

    /** @return array<string, mixed> */
    private function formData(?PurchaseOrder $po = null): array
    {
        $companyId = $this->scope()->id();

        return [
            'po' => $po,
            'suppliers' => Supplier::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(),
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(),
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()->forCompany($companyId)->where('is_active', true)->orderBy('sku')->get(['id', 'product_id', 'sku', 'name']),
            'units' => Unit::query()->with('category:id,code,name,is_convertible')->where('is_active', true)->orderBy('sort_order')->get(['id', 'unit_category_id', 'code', 'name', 'symbol']),
            'godowns' => Godown::query()
                ->forCompany($companyId)
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')
                ->get(),
            'departments' => Department::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'classifications' => PurchaseOrderItem::CLASSIFICATION_LABELS,
        ];
    }

    private function denyUnlessInScope(PurchaseOrder $purchaseOrder): void
    {
        abort_unless($purchaseOrder->company_id === $this->scope()->id(), 403, 'This purchase order belongs to another company.');
    }
}
