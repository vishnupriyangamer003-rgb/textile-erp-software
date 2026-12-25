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

namespace App\Support\Purchase;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptAllocation;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptPackage;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Inventory\StockPostingService;
use App\Support\Units\PackageService;
use App\Support\Units\UnitConverter;
use Illuminate\Support\Facades\DB;

/**
 * Goods Receipt (GRN) drafting, allocation validation, destination override
 * governance, package birth, and stock posting (PLAN Phase 5, doc §7.3–§7.5).
 *
 * Never writes `stock_balances` or `stock_movements` directly — every accepted
 * allocation posts through {@see StockPostingService::receive()} inside one
 * transaction, while `held_quantity` and `rejected_quantity` never enter the
 * stock ledger.
 */
class GoodsReceiptService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly StockPostingService $stockPosting,
        private readonly PackageService $packages,
        private readonly UnitConverter $converter,
        private readonly DestinationSuggestionService $suggestions,
        private readonly PurchaseOrderService $purchaseOrders,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Stage a draft GRN (PO-backed or standalone) with line items, split
     * allocations, and optional package specifications.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PurchaseException
     */
    public function createDraft(array $data, User $actor): GoodsReceipt
    {
        return DB::transaction(function () use ($data, $actor): GoodsReceipt {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id ?? 0);

            if ($companyId <= 0) {
                throw new PurchaseException('Company context is required to create a goods receipt.');
            }

            $po = null;
            if (isset($data['purchase_order_id']) && $data['purchase_order_id'] !== '') {
                $po = PurchaseOrder::query()
                    ->where('id', (int) $data['purchase_order_id'])
                    ->where('company_id', $companyId)
                    ->first();

                if ($po === null) {
                    throw new PurchaseException('Selected purchase order does not exist in this company.');
                }

                if (! in_array($po->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED], true)) {
                    throw new PurchaseException("Purchase order {$po->po_number} must be approved or partially received before creating a GRN.");
                }
            }

            $supplierId = (int) ($data['supplier_id'] ?? ($po?->supplier_id ?? 0));
            $supplier = Supplier::query()
                ->where('id', $supplierId)
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($supplier === null) {
                throw new PurchaseException('Selected supplier is missing, inactive, or belongs to another company.');
            }

            if ($po !== null && $supplier->id !== (int) $po->supplier_id) {
                throw new PurchaseException("Supplier {$supplier->code} does not match purchase order {$po->po_number}.");
            }

            $branchId = $this->optionalActiveBranchId($companyId, $data['branch_id'] ?? null);
            $grnNumber = $this->resolveGrnNumber($companyId, $data['grn_number'] ?? null);
            if (! isset($data['receipt_date']) || trim((string) $data['receipt_date']) === '') {
                throw new PurchaseException('Receipt date is required.');
            }
            $rawItems = (array) ($data['items'] ?? []);

            if ($rawItems === []) {
                throw new PurchaseException('A goods receipt must contain at least one line item.');
            }

            $grn = GoodsReceipt::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'grn_number' => $grnNumber,
                'purchase_order_id' => $po?->id,
                'supplier_id' => $supplier->id,
                'receipt_date' => $data['receipt_date'],
                'supplier_challan_no' => $this->nullableTrimmed($data['supplier_challan_no'] ?? null),
                'vehicle_no' => $this->nullableTrimmed($data['vehicle_no'] ?? null),
                'status' => GoodsReceipt::STATUS_DRAFT,
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
                'received_by' => $actor->id,
            ]);

            $seenPackageCodes = [];

            foreach (array_values($rawItems) as $index => $line) {
                $lineNo = $index + 1;
                $poItem = null;

                if (isset($line['purchase_order_item_id']) && $line['purchase_order_item_id'] !== '') {
                    if ($po === null) {
                        throw new PurchaseException("Line {$lineNo}: cannot link a purchase order item on a standalone GRN.");
                    }

                    $poItem = PurchaseOrderItem::query()
                        ->where('id', (int) $line['purchase_order_item_id'])
                        ->where('company_id', $companyId)
                        ->where('purchase_order_id', $po->id)
                        ->first();

                    if ($poItem === null) {
                        throw new PurchaseException("Line {$lineNo}: purchase order item does not belong to PO {$po->po_number}.");
                    }
                }

                $providedClassification = array_key_exists('item_classification', $line)
                    && trim((string) $line['item_classification']) !== ''
                    ? trim((string) $line['item_classification'])
                    : null;

                if ($poItem !== null && $providedClassification !== null && $providedClassification !== $poItem->item_classification) {
                    throw new PurchaseException("Line {$lineNo}: item classification does not match the linked PO line.");
                }

                $classification = $poItem !== null
                    ? $poItem->item_classification
                    : ($providedClassification ?? '');

                if (! in_array($classification, PurchaseOrderItem::CLASSIFICATIONS, true)) {
                    throw new PurchaseException("Line {$lineNo}: invalid item classification '{$classification}'.");
                }

                $productId = (int) ($line['product_id'] ?? $poItem?->product_id ?? 0);
                $product = Product::query()
                    ->where('id', $productId)
                    ->where('company_id', $companyId)
                    ->where('is_active', true)
                    ->first();

                if ($product === null) {
                    throw new PurchaseException("Line {$lineNo}: selected product is missing, inactive, or belongs to another company.");
                }

                if ($poItem !== null && $product->id !== (int) $poItem->product_id) {
                    throw new PurchaseException("Line {$lineNo}: product does not match the linked PO line.");
                }

                $variantId = array_key_exists('product_variant_id', $line)
                    ? ($line['product_variant_id'] !== '' && $line['product_variant_id'] !== null ? (int) $line['product_variant_id'] : null)
                    : $poItem?->product_variant_id;

                if ($variantId !== null) {
                    $variantOk = ProductVariant::query()
                        ->where('id', $variantId)
                        ->where('company_id', $companyId)
                        ->where('product_id', $product->id)
                        ->where('is_active', true)
                        ->exists();

                    if (! $variantOk) {
                        throw new PurchaseException("Line {$lineNo}: selected variant is invalid or inactive for {$product->code}.");
                    }
                }

                if ($poItem !== null && $variantId !== $poItem->product_variant_id) {
                    throw new PurchaseException("Line {$lineNo}: variant does not match the linked PO line.");
                }

                $unitId = (int) ($line['unit_id'] ?? $poItem?->unit_id ?? 0);
                $unit = Unit::query()
                    ->where('id', $unitId)
                    ->where('is_active', true)
                    ->first();

                if ($unit === null) {
                    throw new PurchaseException("Line {$lineNo}: selected unit is missing or inactive.");
                }

                $receivedQty = round((float) ($line['received_quantity'] ?? 0), self::PRECISION);
                $acceptedQty = round((float) ($line['accepted_quantity'] ?? 0), self::PRECISION);
                $rejectedQty = round((float) ($line['rejected_quantity'] ?? 0), self::PRECISION);
                $heldQty = round((float) ($line['held_quantity'] ?? 0), self::PRECISION);

                $this->assertDisjointQuantities($lineNo, $receivedQty, $acceptedQty, $rejectedQty, $heldQty);

                $stockUnit = $this->purchaseOrders->resolveStockUnit($companyId, $product, $unit->id);
                // Ensure conversion is valid for this line even if accepted is 0
                $this->converter->convert($receivedQty, $unit, $stockUnit, $product);
                $acceptedStockQty = $acceptedQty > 0
                    ? $this->converter->convert($acceptedQty, $unit, $stockUnit, $product)
                    : 0.0;

                if ($poItem !== null) {
                    $poConsumable = $this->converter->convert(
                        round($acceptedQty + $heldQty, self::PRECISION),
                        $unit,
                        $poItem->unit_id,
                        $product,
                    );

                    if ($poConsumable > $poItem->pendingQuantity()) {
                        throw new PurchaseException(sprintf(
                            'Line %d: accepted + held quantity (%s) exceeds PO line pending capacity (%s).',
                            $lineNo,
                            $this->fmt($poConsumable),
                            $this->fmt($poItem->pendingQuantity()),
                        ));
                    }
                }

                $suggestion = $this->suggestions->suggest($companyId, $product, $classification, $poItem);

                $grnItem = $grn->items()->create([
                    'company_id' => $companyId,
                    'purchase_order_item_id' => $poItem?->id,
                    'line_no' => $lineNo,
                    'item_classification' => $classification,
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'unit_id' => $unit->id,
                    'stock_unit_id' => $stockUnit->id,
                    'received_quantity' => $receivedQty,
                    'accepted_quantity' => $acceptedQty,
                    'rejected_quantity' => $rejectedQty,
                    'held_quantity' => $heldQty,
                    'accepted_stock_quantity' => $acceptedStockQty,
                    'quality_status' => $this->resolveQualityStatus($acceptedQty, $heldQty, $rejectedQty),
                    'hold_reason' => $this->nullableTrimmed($line['hold_reason'] ?? null),
                    'rejection_reason' => $this->nullableTrimmed($line['rejection_reason'] ?? null),
                    'suggested_godown_id' => $suggestion['godown_id'],
                    'suggested_location_id' => $suggestion['location_id'],
                    'suggestion_rule' => $suggestion['rule'],
                    'notes' => $this->nullableTrimmed($line['notes'] ?? null),
                ]);

                $rawAllocations = array_values((array) ($line['allocations'] ?? []));
                $this->createLineAllocations(
                    $companyId,
                    $grnItem,
                    $product,
                    $unit,
                    $stockUnit,
                    $acceptedQty,
                    $acceptedStockQty,
                    $suggestion,
                    $rawAllocations,
                    $seenPackageCodes,
                    $lineNo,
                );
            }

            return $grn->load('items.allocations.packages');
        });
    }

    /**
     * Post a draft GRN: lock header & PO items, verify allocations and override
     * governance, create packages with their storage address, post accepted
     * stock via {@see StockPostingService::receive()}, and roll up PO progress.
     *
     * @throws PurchaseException
     */
    public function post(GoodsReceipt $grn, User $actor): GoodsReceipt
    {
        return DB::transaction(function () use ($grn, $actor): GoodsReceipt {
            $grn = GoodsReceipt::query()->whereKey($grn->id)->lockForUpdate()->firstOrFail();

            if ($grn->status !== GoodsReceipt::STATUS_DRAFT) {
                throw new PurchaseException("GRN {$grn->grn_number} is already {$grn->status} and cannot be posted.");
            }

            $grn->load([
                'items.allocations.packages',
                'items.product',
                'items.unit',
                'items.stockUnit',
                'items.purchaseOrderItem',
            ]);

            if ($grn->items->isEmpty()) {
                throw new PurchaseException("GRN {$grn->grn_number} has no line items.");
            }

            $po = null;
            $lockedPoItems = collect();

            if ($grn->purchase_order_id !== null) {
                $po = PurchaseOrder::query()
                    ->whereKey($grn->purchase_order_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($po->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED], true)) {
                    throw new PurchaseException("Purchase order {$po->po_number} is '{$po->status}' and cannot receive goods.");
                }

                $poItemIds = $grn->items->pluck('purchase_order_item_id')->filter()->unique()->sort()->values()->all();

                if ($poItemIds !== []) {
                    $lockedPoItems = PurchaseOrderItem::query()
                        ->whereIn('id', $poItemIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');
                }
            }

            foreach ($grn->items as $item) {
                $receivedQty = round((float) $item->received_quantity, self::PRECISION);
                $acceptedQty = round((float) $item->accepted_quantity, self::PRECISION);
                $rejectedQty = round((float) $item->rejected_quantity, self::PRECISION);
                $heldQty = round((float) $item->held_quantity, self::PRECISION);

                $this->assertDisjointQuantities($item->line_no, $receivedQty, $acceptedQty, $rejectedQty, $heldQty);

                $product = $item->product;
                $stockUnit = $item->stockUnit ?? $this->purchaseOrders->resolveStockUnit($grn->company_id, $product, $item->unit_id);
                $acceptedStockQty = $acceptedQty > 0
                    ? $this->converter->convert($acceptedQty, $item->unit_id, $stockUnit->id, $product)
                    : 0.0;

                $item->forceFill([
                    'stock_unit_id' => $stockUnit->id,
                    'accepted_stock_quantity' => $acceptedStockQty,
                    'quality_status' => $this->resolveQualityStatus($acceptedQty, $heldQty, $rejectedQty),
                ])->save();

                if ($item->purchase_order_item_id !== null) {
                    /** @var PurchaseOrderItem|null $poItem */
                    $poItem = $lockedPoItems->get($item->purchase_order_item_id);

                    if ($poItem === null) {
                        throw new PurchaseException("Line {$item->line_no}: linked purchase order item no longer exists.");
                    }

                    if ($item->item_classification !== $poItem->item_classification) {
                        throw new PurchaseException("Line {$item->line_no}: item classification does not match the linked PO line.");
                    }

                    $poReceived = $this->converter->convert($receivedQty, $item->unit_id, $poItem->unit_id, $product);
                    $poConsumable = $this->converter->convert(
                        round($acceptedQty + $heldQty, self::PRECISION),
                        $item->unit_id,
                        $poItem->unit_id,
                        $product,
                    );

                    if ($heldQty === 0.0) {
                        $poAccepted = $acceptedQty > 0 ? $poConsumable : 0.0;
                        $poHeld = 0.0;
                    } elseif ($acceptedQty === 0.0) {
                        $poAccepted = 0.0;
                        $poHeld = $poConsumable;
                    } else {
                        $poAccepted = min(
                            $poConsumable,
                            $this->converter->convert($acceptedQty, $item->unit_id, $poItem->unit_id, $product),
                        );
                        $poHeld = max(0.0, round($poConsumable - $poAccepted, self::PRECISION));
                    }

                    $poRejected = $rejectedQty > 0 ? $this->converter->convert($rejectedQty, $item->unit_id, $poItem->unit_id, $product) : 0.0;
                    $pending = $poItem->pendingQuantity();

                    if ($poConsumable > $pending) {
                        throw new PurchaseException(sprintf(
                            'Line %d: accepted + held quantity (%s) exceeds PO line pending capacity (%s).',
                            $item->line_no,
                            $this->fmt($poConsumable),
                            $this->fmt($pending),
                        ));
                    }

                    $poItem->forceFill([
                        'received_quantity' => round((float) $poItem->received_quantity + $poReceived, self::PRECISION),
                        'accepted_quantity' => round((float) $poItem->accepted_quantity + $poAccepted, self::PRECISION),
                        'rejected_quantity' => round((float) $poItem->rejected_quantity + $poRejected, self::PRECISION),
                        'held_quantity' => round((float) $poItem->held_quantity + $poHeld, self::PRECISION),
                    ])->save();
                }

                // Held & rejected quantities NEVER enter the stock ledger.
                if ($acceptedQty === 0.0) {
                    if ($item->allocations->isNotEmpty()) {
                        throw new PurchaseException("Line {$item->line_no}: allocations must be empty when accepted quantity is zero.");
                    }

                    continue;
                }

                if ($item->allocations->isEmpty()) {
                    throw new PurchaseException("Line {$item->line_no}: accepted stock requires at least one godown allocation.");
                }

                $allocSum = round((float) $item->allocations->sum('quantity'), self::PRECISION);

                if ($allocSum !== $acceptedQty) {
                    throw new PurchaseException(sprintf(
                        'Line %d: allocation total (%s) must equal accepted quantity (%s).',
                        $item->line_no,
                        $this->fmt($allocSum),
                        $this->fmt($acceptedQty),
                    ));
                }

                $allocations = $item->allocations->values();
                $lastIndex = $allocations->count() - 1;
                $runningStock = 0.0;

                foreach ($allocations as $idx => $allocation) {
                    $allocQty = round((float) $allocation->quantity, self::PRECISION);

                    if ($allocQty <= 0) {
                        throw new PurchaseException("Line {$item->line_no}: every allocation quantity must be greater than zero.");
                    }

                    if ($idx < $lastIndex) {
                        $allocStockQty = $this->converter->convert($allocQty, $item->unit_id, $stockUnit->id, $product);
                        $runningStock = round($runningStock + $allocStockQty, self::PRECISION);
                    } else {
                        $allocStockQty = round($acceptedStockQty - $runningStock, self::PRECISION);
                    }

                    if ($allocStockQty <= 0) {
                        throw new PurchaseException("Line {$item->line_no}: converted allocation stock quantity must be greater than zero.");
                    }

                    $isOverride = $this->suggestions->isOverride(
                        $item->suggested_godown_id,
                        $item->suggested_location_id,
                        (int) $allocation->godown_id,
                        $allocation->location_id,
                    );

                    if ($isOverride) {
                        if (! $actor->can('purchase.approve')) {
                            throw new PurchaseException('Overriding the suggested storage destination requires the purchase.approve permission.');
                        }

                        if (trim((string) $allocation->override_reason) === '') {
                            throw new PurchaseException('Overriding the suggested storage destination requires a non-empty override reason.');
                        }

                        $allocation->forceFill([
                            'is_override' => true,
                            'overridden_by' => $actor->id,
                            'overridden_at' => now(),
                            'stock_quantity' => $allocStockQty,
                        ])->save();

                        $this->audit->log(
                            'destination_overridden',
                            $allocation,
                            [
                                'godown_id' => $item->suggested_godown_id,
                                'location_id' => $item->suggested_location_id,
                            ],
                            [
                                'godown_id' => $allocation->godown_id,
                                'location_id' => $allocation->location_id,
                                'reason' => $allocation->override_reason,
                            ],
                        );
                    } else {
                        $allocation->forceFill([
                            'is_override' => false,
                            'stock_quantity' => $allocStockQty,
                        ])->save();
                    }

                    $this->postAllocationStock($grn, $item, $allocation, $stockUnit, $actor);
                }
            }

            if ($po !== null) {
                $this->purchaseOrders->refreshReceiptProgress($po);
            }

            $grn->forceFill([
                'status' => GoodsReceipt::STATUS_POSTED,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ])->save();

            return $grn->fresh(['items.allocations.packages', 'purchaseOrder.items']);
        });
    }

    /**
     * Total quantity held in QA across posted GRNs for a product (and optional
     * variant), expressed in each line's stock unit.
     */
    public function heldStockTotal(int $companyId, int $productId, ?int $variantId = null): float
    {
        $items = GoodsReceiptItem::query()
            ->with(['product', 'unit', 'stockUnit'])
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->when($variantId !== null, fn ($q) => $q->where('product_variant_id', $variantId))
            ->where('held_quantity', '>', 0)
            ->whereHas('goodsReceipt', fn ($q) => $q->where('status', GoodsReceipt::STATUS_POSTED))
            ->get();

        $total = 0.0;

        foreach ($items as $item) {
            $held = (float) $item->held_quantity;

            if ($item->stock_unit_id !== null && $item->stock_unit_id !== $item->unit_id) {
                $held = $this->converter->convert($held, $item->unit_id, $item->stock_unit_id, $item->product);
            }

            $total = round($total + $held, self::PRECISION);
        }

        return $total;
    }

    // ------------------------------------------------------------- internals

    /**
     * @param  array{godown_id: int|null, location_id: int|null, rule: string}  $suggestion
     * @param  array<int, array<string, mixed>>  $rawAllocations
     * @param  array<string, bool>  $seenPackageCodes
     */
    private function createLineAllocations(
        int $companyId,
        GoodsReceiptItem $grnItem,
        Product $product,
        Unit $lineUnit,
        Unit $stockUnit,
        float $acceptedQty,
        float $acceptedStockQty,
        array $suggestion,
        array $rawAllocations,
        array &$seenPackageCodes,
        int $lineNo,
    ): void {
        if ($acceptedQty === 0.0) {
            if ($rawAllocations !== []) {
                throw new PurchaseException("Line {$lineNo}: allocations must be empty when accepted quantity is zero.");
            }

            return;
        }

        if ($rawAllocations === []) {
            throw new PurchaseException("Line {$lineNo}: accepted quantity requires at least one storage allocation.");
        }

        $allocSum = 0.0;
        $prepared = [];

        foreach ($rawAllocations as $alloc) {
            $qty = round((float) ($alloc['quantity'] ?? 0), self::PRECISION);

            if ($qty <= 0) {
                throw new PurchaseException("Line {$lineNo}: every allocation quantity must be greater than zero.");
            }

            $godownId = (int) ($alloc['godown_id'] ?? 0);
            $godownOk = Godown::query()
                ->where('id', $godownId)
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->exists();

            if (! $godownOk) {
                throw new PurchaseException("Line {$lineNo}: allocation godown is missing, inactive, or belongs to another company.");
            }

            $locationId = isset($alloc['location_id']) && $alloc['location_id'] !== ''
                ? (int) $alloc['location_id']
                : null;

            if ($locationId !== null) {
                $locOk = Location::query()
                    ->where('id', $locationId)
                    ->where('company_id', $companyId)
                    ->where('godown_id', $godownId)
                    ->where('is_active', true)
                    ->exists();

                if (! $locOk) {
                    throw new PurchaseException("Line {$lineNo}: allocation location does not belong to the chosen godown or is inactive.");
                }
            }

            $departmentId = isset($alloc['department_id']) && $alloc['department_id'] !== ''
                ? (int) $alloc['department_id']
                : null;

            if ($departmentId !== null) {
                $deptOk = Department::query()
                    ->where('id', $departmentId)
                    ->where('company_id', $companyId)
                    ->where('is_active', true)
                    ->exists();

                if (! $deptOk) {
                    throw new PurchaseException("Line {$lineNo}: allocation department is missing, inactive, or belongs to another company.");
                }
            }

            $allocSum = round($allocSum + $qty, self::PRECISION);
            $prepared[] = [
                'godown_id' => $godownId,
                'location_id' => $locationId,
                'department_id' => $departmentId,
                'quantity' => $qty,
                'override_reason' => $this->nullableTrimmed($alloc['override_reason'] ?? null),
                'packages' => array_values((array) ($alloc['packages'] ?? [])),
            ];
        }

        if ($allocSum !== $acceptedQty) {
            throw new PurchaseException(sprintf(
                'Line %d: allocation total (%s) must equal accepted quantity (%s).',
                $lineNo,
                $this->fmt($allocSum),
                $this->fmt($acceptedQty),
            ));
        }

        $lastIndex = count($prepared) - 1;
        $runningStock = 0.0;

        foreach ($prepared as $idx => $entry) {
            if ($idx < $lastIndex) {
                $allocStockQty = $this->converter->convert($entry['quantity'], $lineUnit, $stockUnit, $product);
                $runningStock = round($runningStock + $allocStockQty, self::PRECISION);
            } else {
                $allocStockQty = round($acceptedStockQty - $runningStock, self::PRECISION);
            }

            if ($allocStockQty <= 0) {
                throw new PurchaseException("Line {$lineNo}: converted allocation stock quantity must be greater than zero.");
            }

            $isOverride = $this->suggestions->isOverride(
                $suggestion['godown_id'],
                $suggestion['location_id'],
                $entry['godown_id'],
                $entry['location_id'],
            );

            $allocation = GoodsReceiptAllocation::create([
                'company_id' => $companyId,
                'goods_receipt_item_id' => $grnItem->id,
                'godown_id' => $entry['godown_id'],
                'location_id' => $entry['location_id'],
                'department_id' => $entry['department_id'],
                'quantity' => $entry['quantity'],
                'stock_quantity' => $allocStockQty,
                'suggested_godown_id' => $suggestion['godown_id'],
                'suggested_location_id' => $suggestion['location_id'],
                'is_override' => $isOverride,
                'override_reason' => $entry['override_reason'],
            ]);

            $this->createAllocationPackages(
                $companyId,
                $grnItem,
                $allocation,
                $stockUnit,
                $allocStockQty,
                $entry['packages'],
                $seenPackageCodes,
                $lineNo,
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawPackages
     * @param  array<string, bool>  $seenPackageCodes
     */
    private function createAllocationPackages(
        int $companyId,
        GoodsReceiptItem $grnItem,
        GoodsReceiptAllocation $allocation,
        Unit $stockUnit,
        float $allocStockQty,
        array $rawPackages,
        array &$seenPackageCodes,
        int $lineNo,
    ): void {
        if ($rawPackages === []) {
            return;
        }

        if ($stockUnit->category?->is_convertible !== true) {
            throw new PurchaseException("Line {$lineNo}: stock unit {$stockUnit->code} must be a convertible measurement unit.");
        }

        $packagesTotal = 0.0;

        foreach ($rawPackages as $pkg) {
            $qty = round((float) ($pkg['quantity'] ?? 0), self::PRECISION);

            if ($qty <= 0) {
                throw new PurchaseException("Line {$lineNo}: package quantity must be greater than zero.");
            }

            $packageType = Unit::with('category')->find((int) ($pkg['package_type_id'] ?? 0));

            if ($packageType === null || ! $packageType->is_active || $packageType->category?->is_convertible !== false) {
                throw new PurchaseException("Line {$lineNo}: package type must be an active non-convertible packaging unit.");
            }

            $quantityType = (string) ($pkg['quantity_type'] ?? InventoryPackage::QUANTITY_ACTUAL);

            if (! in_array($quantityType, [InventoryPackage::QUANTITY_ACTUAL, InventoryPackage::QUANTITY_STANDARD], true)) {
                throw new PurchaseException("Line {$lineNo}: package quantity_type must be 'actual' or 'standard'.");
            }

            $standardQty = isset($pkg['standard_quantity']) && $pkg['standard_quantity'] !== ''
                ? round((float) $pkg['standard_quantity'], self::PRECISION)
                : null;

            if ($quantityType === InventoryPackage::QUANTITY_STANDARD && ($standardQty === null || $standardQty <= 0)) {
                throw new PurchaseException("Line {$lineNo}: standard packages require a standard_quantity greater than zero.");
            }

            $packageCode = $this->nullableTrimmed($pkg['package_code'] ?? null);

            if ($packageCode !== null) {
                if (isset($seenPackageCodes[$packageCode])) {
                    throw new PurchaseException("Line {$lineNo}: duplicate package code '{$packageCode}' in this receipt.");
                }

                $exists = InventoryPackage::query()
                    ->where('company_id', $companyId)
                    ->where('package_code', $packageCode)
                    ->exists();

                if ($exists) {
                    throw new PurchaseException("Line {$lineNo}: package code '{$packageCode}' already exists in this company.");
                }

                $seenPackageCodes[$packageCode] = true;
            }

            $packagesTotal = round($packagesTotal + $qty, self::PRECISION);

            if ($packagesTotal > $allocStockQty) {
                throw new PurchaseException(sprintf(
                    'Line %d: packaged quantity (%s) exceeds allocation stock quantity (%s).',
                    $lineNo,
                    $this->fmt($packagesTotal),
                    $this->fmt($allocStockQty),
                ));
            }

            GoodsReceiptPackage::create([
                'company_id' => $companyId,
                'goods_receipt_item_id' => $grnItem->id,
                'goods_receipt_allocation_id' => $allocation->id,
                'package_code' => $packageCode,
                'package_type_id' => $packageType->id,
                'quantity_type' => $quantityType,
                'standard_quantity' => $standardQty,
                'quantity' => $qty,
                'note' => $this->nullableTrimmed($pkg['note'] ?? null),
            ]);
        }
    }

    private function postAllocationStock(
        GoodsReceipt $grn,
        GoodsReceiptItem $item,
        GoodsReceiptAllocation $allocation,
        Unit $stockUnit,
        User $actor,
    ): void {
        $allocStockQty = round((float) $allocation->stock_quantity, self::PRECISION);
        $packagesTotal = 0.0;

        foreach ($allocation->packages as $pkgSpec) {
            $pkgQty = round((float) $pkgSpec->quantity, self::PRECISION);

            if ($pkgQty <= 0) {
                throw new PurchaseException("Line {$item->line_no}: package quantity must be greater than zero.");
            }

            $packagesTotal = round($packagesTotal + $pkgQty, self::PRECISION);

            if ($packagesTotal > $allocStockQty) {
                throw new PurchaseException("Line {$item->line_no}: packaged quantity exceeds allocation stock quantity.");
            }

            if ($pkgSpec->package_code !== null) {
                $exists = InventoryPackage::query()
                    ->where('company_id', $grn->company_id)
                    ->where('package_code', $pkgSpec->package_code)
                    ->exists();

                if ($exists) {
                    throw new PurchaseException("Package code '{$pkgSpec->package_code}' already exists in this company.");
                }
            }

            $pkgAttributes = [
                'company_id' => $grn->company_id,
                'package_type_id' => $pkgSpec->package_type_id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'stock_unit_id' => $stockUnit->id,
                'quantity_type' => $pkgSpec->quantity_type,
                'standard_quantity' => $pkgSpec->standard_quantity,
                'original_quantity' => $pkgQty,
                'lineage' => PackageMovement::TYPE_RECEIPT,
                'godown_id' => $allocation->godown_id,
                'location_id' => $allocation->location_id,
                'note' => $pkgSpec->note ?? "Received on {$grn->grn_number}",
            ];

            if ($pkgSpec->package_code !== null) {
                $pkgAttributes['package_code'] = $pkgSpec->package_code;
            }

            $package = $this->packages->create(
                $pkgAttributes,
                $actor->id,
                $grn->grn_number,
                PackageMovement::TYPE_RECEIPT,
            );

            $movement = $this->stockPosting->receive([
                'company_id' => $grn->company_id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'package_id' => $package->id,
                'godown_id' => $allocation->godown_id,
                'location_id' => $allocation->location_id,
                'department_id' => $allocation->department_id,
                'quantity' => $pkgQty,
                'reference' => $grn->grn_number,
                'note' => $pkgSpec->note ?? "GRN {$grn->grn_number} package {$package->package_code}",
                'user_id' => $actor->id,
            ]);

            $pkgSpec->forceFill([
                'inventory_package_id' => $package->id,
                'package_code' => $package->package_code,
                'stock_movement_id' => $movement->id,
            ])->save();
        }

        $remainder = round($allocStockQty - $packagesTotal, self::PRECISION);

        if ($remainder > 0) {
            $movement = $this->stockPosting->receive([
                'company_id' => $grn->company_id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'package_id' => null,
                'godown_id' => $allocation->godown_id,
                'location_id' => $allocation->location_id,
                'department_id' => $allocation->department_id,
                'quantity' => $remainder,
                'reference' => $grn->grn_number,
                'note' => $item->notes ?? "GRN {$grn->grn_number}",
                'user_id' => $actor->id,
            ]);

            $allocation->forceFill(['stock_movement_id' => $movement->id])->save();
        }
    }

    private function assertDisjointQuantities(
        int $lineNo,
        float $received,
        float $accepted,
        float $rejected,
        float $held,
    ): void {
        if ($received <= 0) {
            throw new PurchaseException("Line {$lineNo}: received quantity must be greater than zero.");
        }

        if ($accepted < 0 || $rejected < 0 || $held < 0) {
            throw new PurchaseException("Line {$lineNo}: accepted, rejected, and held quantities cannot be negative.");
        }

        if (round($accepted + $rejected + $held, self::PRECISION) !== $received) {
            throw new PurchaseException(sprintf(
                'Line %d: accepted (%s) + rejected (%s) + held (%s) must equal received (%s).',
                $lineNo,
                $this->fmt($accepted),
                $this->fmt($rejected),
                $this->fmt($held),
                $this->fmt($received),
            ));
        }
    }

    private function resolveQualityStatus(float $accepted, float $held, float $rejected): string
    {
        return match (true) {
            $accepted > 0 && $held === 0.0 && $rejected === 0.0 => GoodsReceiptItem::QUALITY_ACCEPTED,
            $accepted === 0.0 && $held > 0 && $rejected === 0.0 => GoodsReceiptItem::QUALITY_HOLD,
            $accepted === 0.0 && $held === 0.0 && $rejected > 0 => GoodsReceiptItem::QUALITY_REJECTED,
            default => GoodsReceiptItem::QUALITY_PARTIAL,
        };
    }

    private function optionalActiveBranchId(int $companyId, mixed $branchId): ?int
    {
        if ($branchId === null || $branchId === '') {
            return null;
        }

        $id = (int) $branchId;
        $exists = Branch::query()
            ->where('id', $id)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->exists();

        if (! $exists) {
            throw new PurchaseException('Selected branch is missing, inactive, or belongs to another company.');
        }

        return $id;
    }

    private function resolveGrnNumber(int $companyId, mixed $requested): string
    {
        $number = strtoupper(trim((string) ($requested ?? '')));

        if ($number !== '') {
            $exists = GoodsReceipt::query()
                ->where('company_id', $companyId)
                ->where('grn_number', $number)
                ->exists();

            if ($exists) {
                throw new PurchaseException("GRN number {$number} already exists in this company.");
            }

            return $number;
        }

        $next = (int) GoodsReceipt::query()
            ->where('company_id', $companyId)
            ->max('id') + 1;

        do {
            $candidate = 'GRN-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (
            GoodsReceipt::query()
                ->where('company_id', $companyId)
                ->where('grn_number', $candidate)
                ->exists()
        );

        return $candidate;
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, self::PRECISION, '.', ''), '0'), '.');
    }
}
