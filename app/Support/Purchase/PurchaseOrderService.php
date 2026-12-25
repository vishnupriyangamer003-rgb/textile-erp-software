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
use App\Models\GoodsReceiptItem;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnitSetting;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\SuperAdmin\UsageMeterService;
use App\Support\Units\UnitConverter;
use Illuminate\Support\Facades\DB;

/**
 * Purchase Order lifecycle, line validation, stock-unit resolution, and
 * receipt-progress rollup (PLAN Phase 5, doc §7.1–§7.2).
 */
class PurchaseOrderService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly UnitConverter $converter,
    ) {}

    /**
     * Resolve the authoritative `stock_unit` for a PO/GRN line and guard
     * against unconfigured packaging units or unit drift across transactions.
     *
     * @throws PurchaseException
     */
    public function resolveStockUnit(
        int $companyId,
        Product $product,
        int $lineUnitId,
        ?int $ignorePurchaseOrderId = null,
    ): Unit {
        $setting = ProductUnitSetting::query()
            ->where('company_id', $companyId)
            ->where('product_id', $product->id)
            ->first();

        if ($setting !== null && $setting->stock_unit_id !== null) {
            $stockUnit = Unit::with('category')->find($setting->stock_unit_id);

            if ($stockUnit === null) {
                throw new PurchaseException("Configured stock unit for {$product->code} no longer exists.");
            }

            return $stockUnit;
        }

        $lineUnit = Unit::with('category')->find($lineUnitId);

        if ($lineUnit === null || ! $lineUnit->is_active) {
            throw new PurchaseException('Selected unit does not exist or is inactive.');
        }

        if ($lineUnit->category?->is_convertible !== true) {
            throw new PurchaseException(
                "{$lineUnit->code} is a packaging unit — configure a stock unit and conversion for {$product->code} in Product Unit Settings first.",
            );
        }

        $establishedUnitId = $this->establishedStockUnitId($companyId, $product->id, $ignorePurchaseOrderId);

        if ($establishedUnitId !== null && $establishedUnitId !== $lineUnit->id) {
            $established = Unit::find($establishedUnitId);
            $establishedCode = $established?->code ?? (string) $establishedUnitId;

            throw new PurchaseException(
                "Unit drift refused for {$product->code}: prior records use {$establishedCode}, not {$lineUnit->code}. Configure Product Unit Settings first.",
            );
        }

        return $lineUnit;
    }

    /**
     * Create a new draft Purchase Order with validated line items.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PurchaseException
     */
    public function create(array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $actor): PurchaseOrder {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id ?? 0);

            if ($companyId <= 0) {
                throw new PurchaseException('Company context is required to create a purchase order.');
            }

            $supplier = $this->requireActiveSupplier($companyId, (int) ($data['supplier_id'] ?? 0));
            $branchId = $this->optionalActiveBranchId($companyId, $data['branch_id'] ?? null);
            $poNumber = $this->resolvePoNumber($companyId, $data['po_number'] ?? null);
            if (! isset($data['order_date']) || trim((string) $data['order_date']) === '') {
                throw new PurchaseException('Order date is required.');
            }
            $lines = $this->validateLines($companyId, (array) ($data['items'] ?? []));

            $po = PurchaseOrder::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'po_number' => $poNumber,
                'supplier_id' => $supplier->id,
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'status' => PurchaseOrder::STATUS_DRAFT,
                'reference' => $this->nullableTrimmed($data['reference'] ?? null),
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
                'created_by' => $actor->id,
            ]);

            $this->insertLines($po, $lines);

            // Phase 28.2 — advisory metering only.
            app(UsageMeterService::class)->increment(
                $companyId,
                UsageMeterService::METRIC_ORDERS_TODAY,
            );

            return $po->load('items');
        });
    }

    /**
     * Update a draft Purchase Order and replace its line items.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PurchaseException
     */
    public function update(PurchaseOrder $po, array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $data): PurchaseOrder {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($po->status !== PurchaseOrder::STATUS_DRAFT) {
                throw new PurchaseException("Only draft purchase orders can be edited (current status: {$po->status}).");
            }

            $companyId = (int) $po->company_id;
            $supplier = $this->requireActiveSupplier($companyId, (int) ($data['supplier_id'] ?? $po->supplier_id));
            $branchId = array_key_exists('branch_id', $data)
                ? $this->optionalActiveBranchId($companyId, $data['branch_id'])
                : $po->branch_id;

            $poNumber = array_key_exists('po_number', $data) && trim((string) $data['po_number']) !== ''
                ? $this->resolvePoNumber($companyId, $data['po_number'], $po->id)
                : $po->po_number;

            $lines = $this->validateLines($companyId, (array) ($data['items'] ?? []), $po->id);

            $po->update([
                'branch_id' => $branchId,
                'po_number' => $poNumber,
                'supplier_id' => $supplier->id,
                'order_date' => $data['order_date'] ?? $po->order_date,
                'expected_date' => array_key_exists('expected_date', $data) ? $data['expected_date'] : $po->expected_date,
                'reference' => array_key_exists('reference', $data) ? $this->nullableTrimmed($data['reference']) : $po->reference,
                'notes' => array_key_exists('notes', $data) ? $this->nullableTrimmed($data['notes']) : $po->notes,
            ]);

            $po->items()->delete();
            $this->insertLines($po, $lines);

            return $po->fresh('items');
        });
    }

    /**
     * Submit a draft PO for approval (`draft` → `submitted`).
     *
     * @throws PurchaseException
     */
    public function submit(PurchaseOrder $po, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $actor): PurchaseOrder {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if ($po->status !== PurchaseOrder::STATUS_DRAFT) {
                throw new PurchaseException("Only draft purchase orders can be submitted (current status: {$po->status}).");
            }

            if (! $po->items()->exists()) {
                throw new PurchaseException('A purchase order must have at least one line item before submission.');
            }

            $po->forceFill([
                'status' => PurchaseOrder::STATUS_SUBMITTED,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
            ])->save();

            return $po->fresh('items');
        });
    }

    /**
     * Approve a PO for receipt (`draft|submitted` → `approved`).
     *
     * @throws PurchaseException
     */
    public function approve(PurchaseOrder $po, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $actor): PurchaseOrder {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! in_array($po->status, [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_SUBMITTED], true)) {
                throw new PurchaseException("Purchase order {$po->po_number} cannot be approved from status '{$po->status}'.");
            }

            if (! $po->items()->exists()) {
                throw new PurchaseException('A purchase order must have at least one line item before approval.');
            }

            $po->forceFill([
                'status' => PurchaseOrder::STATUS_APPROVED,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            return $po->fresh('items');
        });
    }

    /**
     * Short-close a PO (`approved|partially_received` → `closed`).
     *
     * @throws PurchaseException
     */
    public function close(PurchaseOrder $po, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $actor): PurchaseOrder {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! in_array($po->status, [PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED], true)) {
                throw new PurchaseException("Purchase order {$po->po_number} cannot be closed from status '{$po->status}'.");
            }

            $po->forceFill([
                'status' => PurchaseOrder::STATUS_CLOSED,
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ])->save();

            $po->items()
                ->whereIn('status', [PurchaseOrderItem::STATUS_OPEN, PurchaseOrderItem::STATUS_PARTIALLY_RECEIVED])
                ->update(['status' => PurchaseOrderItem::STATUS_CLOSED]);

            return $po->fresh('items');
        });
    }

    /**
     * Cancel a PO (`draft|submitted|approved` with zero receipts/GRNs → `cancelled`).
     *
     * @throws PurchaseException
     */
    public function cancel(PurchaseOrder $po, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($po): PurchaseOrder {
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();

            if (! in_array($po->status, [
                PurchaseOrder::STATUS_DRAFT,
                PurchaseOrder::STATUS_SUBMITTED,
                PurchaseOrder::STATUS_APPROVED,
            ], true)) {
                throw new PurchaseException("Purchase order {$po->po_number} cannot be cancelled from status '{$po->status}'.");
            }

            if ($po->goodsReceipts()->exists() || $po->items()->where('received_quantity', '>', 0)->exists()) {
                throw new PurchaseException("Purchase order {$po->po_number} already has goods receipts and cannot be cancelled — close it instead.");
            }

            $po->forceFill(['status' => PurchaseOrder::STATUS_CANCELLED])->save();

            $po->items()->update(['status' => PurchaseOrderItem::STATUS_CANCELLED]);

            return $po->fresh('items');
        });
    }

    /**
     * Recompute line-level and header-level receipt statuses from line totals.
     */
    public function refreshReceiptProgress(PurchaseOrder $po): PurchaseOrder
    {
        $items = $po->items()->get();

        $allAccepted = $items->isNotEmpty();
        $anyReceived = false;

        foreach ($items as $item) {
            $ordered = round((float) $item->ordered_quantity, self::PRECISION);
            $accepted = round((float) $item->accepted_quantity, self::PRECISION);
            $received = round((float) $item->received_quantity, self::PRECISION);

            if ($received > 0) {
                $anyReceived = true;
            }

            if ($accepted < $ordered) {
                $allAccepted = false;
            }

            if (! in_array($item->status, [PurchaseOrderItem::STATUS_CLOSED, PurchaseOrderItem::STATUS_CANCELLED], true)) {
                $nextLineStatus = match (true) {
                    $accepted >= $ordered => PurchaseOrderItem::STATUS_RECEIVED,
                    $received > 0 => PurchaseOrderItem::STATUS_PARTIALLY_RECEIVED,
                    default => PurchaseOrderItem::STATUS_OPEN,
                };

                if ($item->status !== $nextLineStatus) {
                    $item->forceFill(['status' => $nextLineStatus])->save();
                }
            }
        }

        if (! in_array($po->status, [PurchaseOrder::STATUS_CLOSED, PurchaseOrder::STATUS_CANCELLED], true)) {
            $nextStatus = match (true) {
                $allAccepted => PurchaseOrder::STATUS_RECEIVED,
                $anyReceived => PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                default => PurchaseOrder::STATUS_APPROVED,
            };

            if ($po->status !== $nextStatus) {
                $po->forceFill(['status' => $nextStatus])->save();
            }
        }

        return $po->fresh('items');
    }

    // ------------------------------------------------------------- internals

    private function establishedStockUnitId(int $companyId, int $productId, ?int $ignorePurchaseOrderId = null): ?int
    {
        $grnUnitId = GoodsReceiptItem::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->whereNotNull('stock_unit_id')
            ->orderByDesc('id')
            ->value('stock_unit_id');

        if ($grnUnitId !== null) {
            return (int) $grnUnitId;
        }

        $pkgUnitId = InventoryPackage::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->whereNotNull('stock_unit_id')
            ->orderByDesc('id')
            ->value('stock_unit_id');

        if ($pkgUnitId !== null) {
            return (int) $pkgUnitId;
        }

        $poUnitId = PurchaseOrderItem::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->when($ignorePurchaseOrderId !== null, fn ($q) => $q->where('purchase_order_id', '!=', $ignorePurchaseOrderId))
            ->orderByDesc('id')
            ->value('unit_id');

        return $poUnitId !== null ? (int) $poUnitId : null;
    }

    private function requireActiveSupplier(int $companyId, int $supplierId): Supplier
    {
        $supplier = Supplier::query()
            ->where('id', $supplierId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if ($supplier === null) {
            throw new PurchaseException('Selected supplier is missing, inactive, or belongs to another company.');
        }

        return $supplier;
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

    private function resolvePoNumber(int $companyId, mixed $requested, ?int $ignorePoId = null): string
    {
        $number = strtoupper(trim((string) ($requested ?? '')));

        if ($number !== '') {
            $exists = PurchaseOrder::withTrashed()
                ->where('company_id', $companyId)
                ->where('po_number', $number)
                ->when($ignorePoId !== null, fn ($q) => $q->where('id', '!=', $ignorePoId))
                ->exists();

            if ($exists) {
                throw new PurchaseException("Purchase order number {$number} already exists in this company.");
            }

            return $number;
        }

        $next = (int) PurchaseOrder::withTrashed()
            ->where('company_id', $companyId)
            ->max('id') + 1;

        do {
            $candidate = 'PO-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (
            PurchaseOrder::withTrashed()
                ->where('company_id', $companyId)
                ->where('po_number', $candidate)
                ->exists()
        );

        return $candidate;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array<int, array<string, mixed>>
     */
    private function validateLines(int $companyId, array $rawLines, ?int $ignorePoId = null): array
    {
        if ($rawLines === []) {
            throw new PurchaseException('A purchase order must contain at least one line item.');
        }

        $validated = [];

        foreach (array_values($rawLines) as $index => $line) {
            $lineNo = $index + 1;
            $classification = (string) ($line['item_classification'] ?? '');

            if (! in_array($classification, PurchaseOrderItem::CLASSIFICATIONS, true)) {
                throw new PurchaseException("Line {$lineNo}: invalid item classification '{$classification}'.");
            }

            $product = Product::query()
                ->where('id', (int) ($line['product_id'] ?? 0))
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($product === null) {
                throw new PurchaseException("Line {$lineNo}: selected product is missing, inactive, or belongs to another company.");
            }

            $variantId = isset($line['product_variant_id']) && $line['product_variant_id'] !== ''
                ? (int) $line['product_variant_id']
                : null;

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

            $unit = Unit::query()
                ->where('id', (int) ($line['unit_id'] ?? 0))
                ->where('is_active', true)
                ->first();

            if ($unit === null) {
                throw new PurchaseException("Line {$lineNo}: selected unit is missing or inactive.");
            }

            $orderedQty = round((float) ($line['ordered_quantity'] ?? 0), self::PRECISION);

            if ($orderedQty <= 0) {
                throw new PurchaseException("Line {$lineNo}: ordered quantity must be greater than zero.");
            }

            $stockUnit = $this->resolveStockUnit($companyId, $product, $unit->id, $ignorePoId);
            $stockQuantity = $this->converter->convert($orderedQty, $unit, $stockUnit, $product);

            $targetGodownId = isset($line['target_godown_id']) && $line['target_godown_id'] !== ''
                ? (int) $line['target_godown_id']
                : null;
            $targetLocationId = isset($line['target_location_id']) && $line['target_location_id'] !== ''
                ? (int) $line['target_location_id']
                : null;
            $targetDepartmentId = isset($line['target_department_id']) && $line['target_department_id'] !== ''
                ? (int) $line['target_department_id']
                : null;

            if ($targetGodownId !== null) {
                $godownOk = Godown::query()
                    ->where('id', $targetGodownId)
                    ->where('company_id', $companyId)
                    ->where('is_active', true)
                    ->exists();

                if (! $godownOk) {
                    throw new PurchaseException("Line {$lineNo}: target godown is missing, inactive, or belongs to another company.");
                }
            } elseif ($targetLocationId !== null) {
                throw new PurchaseException("Line {$lineNo}: a target location requires a target godown.");
            }

            if ($targetLocationId !== null) {
                $locationOk = Location::query()
                    ->where('id', $targetLocationId)
                    ->where('company_id', $companyId)
                    ->where('godown_id', $targetGodownId)
                    ->where('is_active', true)
                    ->exists();

                if (! $locationOk) {
                    throw new PurchaseException("Line {$lineNo}: target location does not belong to the selected godown or is inactive.");
                }
            }

            if ($targetDepartmentId !== null) {
                $deptOk = Department::query()
                    ->where('id', $targetDepartmentId)
                    ->where('company_id', $companyId)
                    ->where('is_active', true)
                    ->exists();

                if (! $deptOk) {
                    throw new PurchaseException("Line {$lineNo}: target department is missing, inactive, or belongs to another company.");
                }
            }

            $validated[] = [
                'company_id' => $companyId,
                'line_no' => $lineNo,
                'item_classification' => $classification,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'unit_id' => $unit->id,
                'ordered_quantity' => $orderedQty,
                'stock_quantity' => $stockQuantity,
                'received_quantity' => 0,
                'accepted_quantity' => 0,
                'rejected_quantity' => 0,
                'held_quantity' => 0,
                'expected_date' => $line['expected_date'] ?? null,
                'target_godown_id' => $targetGodownId,
                'target_location_id' => $targetLocationId,
                'target_department_id' => $targetDepartmentId,
                'specifications' => $this->nullableTrimmed($line['specifications'] ?? null),
                'status' => PurchaseOrderItem::STATUS_OPEN,
            ];
        }

        return $validated;
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function insertLines(PurchaseOrder $po, array $lines): void
    {
        foreach ($lines as $line) {
            $po->items()->create($line);
        }
    }

    private function nullableTrimmed(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
