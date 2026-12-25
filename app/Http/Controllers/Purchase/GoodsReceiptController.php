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
use App\Http\Requests\Purchase\GoodsReceiptRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Purchase\DestinationSuggestionService;
use App\Support\Purchase\GoodsReceiptService;
use App\Support\Purchase\PurchaseException;
use App\Support\SuperAdmin\SuperAdminDocumentTemplateResolver;
use App\Support\Units\PackageException;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Goods Receipt Note (GRN) screens and stock-posting lifecycle (PLAN Phase 5, doc §7.3–§7.5).
 */
class GoodsReceiptController extends Controller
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

        $grns = GoodsReceipt::query()
            ->forCompany($companyId)
            ->with(['supplier', 'purchaseOrder', 'branch', 'receiver', 'poster'])
            ->withCount('items')
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('grn_number', 'like', $like)
                    ->orWhere('supplier_challan_no', 'like', $like)
                    ->orWhere('vehicle_no', 'like', $like)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like))
                    ->orWhereHas('purchaseOrder', fn ($pq) => $pq->where('po_number', 'like', $like)));
            })
            ->when($status !== '' && in_array($status, GoodsReceipt::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchase.grns.index', [
            'grns' => $grns,
            'term' => $term,
            'status' => $status,
            'statuses' => GoodsReceipt::STATUSES,
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — goods receipts belong to a company.');
        }

        $companyId = $this->scope()->id();
        $po = null;

        if ($request->filled('purchase_order_id')) {
            $poId = $request->integer('purchase_order_id');
            $candidate = PurchaseOrder::query()
                ->with([
                    'supplier',
                    'items.product',
                    'items.variant',
                    'items.unit',
                    'items.targetGodown',
                    'items.targetLocation',
                ])
                ->find($poId);

            if ($candidate === null) {
                return redirect()->route('purchase.grns.create')
                    ->with('error', 'Selected purchase order was not found.');
            }

            abort_unless($candidate->company_id === $companyId, 403, 'This purchase order belongs to another company.');

            if (! in_array($candidate->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED], true)) {
                return redirect()->route('purchase.orders.show', $candidate)
                    ->with('error', "Purchase order {$candidate->po_number} must be approved or partially received before creating a GRN.");
            }

            $po = $candidate;
        }

        return view('purchase.grns.create', $this->formData($po));
    }

    public function store(GoodsReceiptRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();
        $postNow = $request->boolean('post_now');

        if ($postNow && ! $request->user()->can('purchase.update')) {
            abort(403, 'Posting a GRN requires the purchase.update permission.');
        }

        try {
            if ($postNow) {
                $grn = DB::transaction(function () use ($request, $companyId): GoodsReceipt {
                    $grn = app(GoodsReceiptService::class)->createDraft(
                        $request->validated() + ['company_id' => $companyId],
                        $request->user(),
                    );

                    $this->enforceOverridePermission($grn, $request->user());

                    return app(GoodsReceiptService::class)->post($grn, $request->user());
                });
            } else {
                $grn = app(GoodsReceiptService::class)->createDraft(
                    $request->validated() + ['company_id' => $companyId],
                    $request->user(),
                );
            }
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $message = $postNow
            ? "GRN {$grn->grn_number} posted to stock ledger."
            : "GRN {$grn->grn_number} saved as draft.";

        return redirect()
            ->route('purchase.grns.show', $grn)
            ->with('success', $message);
    }

    public function show(GoodsReceipt $goodsReceipt): View
    {
        $this->denyUnlessInScope($goodsReceipt);

        $goodsReceipt->load([
            'supplier',
            'purchaseOrder',
            'branch',
            'receiver',
            'poster',
            'items.product',
            'items.variant',
            'items.unit',
            'items.stockUnit',
            'items.suggestedGodown',
            'items.suggestedLocation',
            'items.purchaseOrderItem',
            'items.allocations.godown',
            'items.allocations.location',
            'items.allocations.department',
            'items.allocations.overriddenBy',
            'items.allocations.stockMovement',
            'items.allocations.packages.packageType',
            'items.allocations.packages.inventoryPackage',
            'items.allocations.packages.stockMovement',
        ]);

        $allocationIds = $goodsReceipt->items
            ->flatMap(fn ($item) => $item->allocations->pluck('id'))
            ->values()
            ->all();

        $overrideAudits = $allocationIds === []
            ? collect()
            : AuditLog::query()
                ->where('auditable_type', 'goods_receipt_allocation')
                ->whereIn('auditable_id', $allocationIds)
                ->where('action', 'destination_overridden')
                ->with('user')
                ->get()
                ->keyBy('auditable_id');

        return view('purchase.grns.show', [
            'grn' => $goodsReceipt,
            'overrideAudits' => $overrideAudits,
        ]);
    }

    /**
     * Phase 18 — 4-preset printable GRN receipt (quantity-only).
     */
    public function print(GoodsReceipt $goodsReceipt): View
    {
        $this->denyUnlessInScope($goodsReceipt);

        $goodsReceipt->load([
            'supplier',
            'purchaseOrder',
            'branch',
            'receiver',
            'poster',
            'items.product',
            'items.variant',
            'items.unit',
            'items.stockUnit',
        ]);

        return view('print.grn-receipt', [
            'goodsReceipt' => $goodsReceipt,
            'tpl' => app(SuperAdminDocumentTemplateResolver::class)
                ->forCompany($goodsReceipt->company_id, 'grn_receipt'),
        ]);
    }

    public function post(Request $request, GoodsReceipt $goodsReceipt): RedirectResponse
    {
        $this->denyUnlessInScope($goodsReceipt);

        if ($goodsReceipt->status === GoodsReceipt::STATUS_DRAFT) {
            $this->enforceOverridePermission($goodsReceipt, $request->user());
        }

        try {
            $grn = app(GoodsReceiptService::class)->post($goodsReceipt, $request->user());
        } catch (PurchaseException|InventoryException|PackageException|UnitConversionException $exception) {
            return redirect()
                ->route('purchase.grns.show', $goodsReceipt)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('purchase.grns.show', $grn)
            ->with('success', "GRN {$grn->grn_number} posted to stock ledger.");
    }

    public function destroy(GoodsReceipt $goodsReceipt): RedirectResponse
    {
        $this->denyUnlessInScope($goodsReceipt);

        if ($goodsReceipt->status !== GoodsReceipt::STATUS_DRAFT) {
            return redirect()
                ->route('purchase.grns.show', $goodsReceipt)
                ->with('error', "Posted GRN {$goodsReceipt->grn_number} is immutable and cannot be deleted.");
        }

        $number = $goodsReceipt->grn_number;
        $goodsReceipt->delete();

        return redirect()
            ->route('purchase.grns.index')
            ->with('success', "Draft GRN {$number} deleted.");
    }

    /** @return array<string, mixed> */
    private function formData(?PurchaseOrder $po = null): array
    {
        $companyId = $this->scope()->id();
        $suggestions = app(DestinationSuggestionService::class);

        $products = Product::query()
            ->forCompany($companyId)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'company_id', 'default_godown_id', 'default_location_id']);

        $productSuggestions = [];
        foreach ($products as $product) {
            $byClass = [];
            foreach (PurchaseOrderItem::CLASSIFICATIONS as $class) {
                $byClass[$class] = $suggestions->suggest($companyId, $product, $class);
            }
            $productSuggestions[$product->id] = $byClass;
        }

        $prefilledItems = [];
        if ($po !== null) {
            foreach ($po->items as $item) {
                $pending = $item->pendingQuantity();
                if ($pending <= 0) {
                    continue;
                }

                $sug = $suggestions->suggest($companyId, $item->product, $item->item_classification, $item);

                $prefilledItems[] = [
                    'purchase_order_item_id' => $item->id,
                    'item_classification' => $item->item_classification,
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'unit_id' => $item->unit_id,
                    'pending_quantity' => $pending,
                    'received_quantity' => $pending,
                    'accepted_quantity' => $pending,
                    'rejected_quantity' => 0,
                    'held_quantity' => 0,
                    'hold_reason' => '',
                    'rejection_reason' => '',
                    'notes' => '',
                    'suggested_godown_id' => $sug['godown_id'],
                    'suggested_location_id' => $sug['location_id'],
                    'suggestion_rule' => $sug['rule'],
                    'allocations' => $sug['godown_id'] !== null ? [[
                        'godown_id' => $sug['godown_id'],
                        'location_id' => $sug['location_id'],
                        'department_id' => $item->target_department_id,
                        'quantity' => $pending,
                        'override_reason' => '',
                        'packages' => [],
                    ]] : [],
                ];
            }
        }

        return [
            'po' => $po,
            'prefilledItems' => $prefilledItems,
            'productSuggestions' => $productSuggestions,
            'approvedOrders' => PurchaseOrder::query()
                ->forCompany($companyId)
                ->whereIn('status', [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
                ->with('supplier:id,code,name')
                ->orderByDesc('id')
                ->get(['id', 'po_number', 'supplier_id', 'branch_id', 'status']),
            'suppliers' => Supplier::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'products' => $products,
            'variants' => ProductVariant::query()->forCompany($companyId)->where('is_active', true)->orderBy('sku')->get(['id', 'product_id', 'sku', 'name']),
            'units' => Unit::query()->with('category:id,code,name,is_convertible')->where('is_active', true)->orderBy('sort_order')->get(['id', 'unit_category_id', 'code', 'name', 'symbol']),
            'packageTypes' => Unit::query()
                ->whereHas('category', fn ($q) => $q->where('is_convertible', false))
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id', 'code', 'name', 'symbol']),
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

    private function enforceOverridePermission(GoodsReceipt $grn, User $user): void
    {
        $suggestions = app(DestinationSuggestionService::class);
        $grn->loadMissing('items.allocations');

        foreach ($grn->items as $item) {
            foreach ($item->allocations as $allocation) {
                $isOverride = $suggestions->isOverride(
                    $item->suggested_godown_id,
                    $item->suggested_location_id,
                    (int) $allocation->godown_id,
                    $allocation->location_id,
                );

                if ($isOverride && ! $user->can('purchase.approve')) {
                    abort(403, 'Overriding the suggested storage destination requires the purchase.approve permission.');
                }
            }
        }
    }

    private function denyUnlessInScope(GoodsReceipt $goodsReceipt): void
    {
        abort_unless($goodsReceipt->company_id === $this->scope()->id(), 403, 'This goods receipt belongs to another company.');
    }
}
