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

namespace App\Support\Sales;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductUnitSetting;
use App\Models\ProductVariant;
use App\Models\PurchaseOrderItem;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\SuperAdmin\UsageMeterService;
use App\Support\Units\UnitConverter;
use Illuminate\Support\Facades\DB;

/**
 * Sales Order lifecycle, stock-unit resolution, live availability preview,
 * and dispatch-progress rollup (PLAN Phase 8, doc §10.1).
 */
class SalesOrderService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly UnitConverter $converter,
        private readonly StockPostingService $stockPosting,
    ) {}

    /**
     * Resolve the authoritative `stock_unit` for a Sales Order / Dispatch line
     * and guard against inactive units, unconfigured packaging units, or unit
     * drift across transactions.
     *
     * @throws SalesException
     */
    public function resolveStockUnit(
        int $companyId,
        Product $product,
        int $lineUnitId,
        ?int $ignoreSalesOrderId = null,
    ): Unit {
        // Explicitly verify `is_active === true` even on identity conversions,
        // because UnitConverter::factor() short-circuits identity before is_active.
        $lineUnit = Unit::with('category')
            ->where('id', $lineUnitId)
            ->where('is_active', true)
            ->first();

        if ($lineUnit === null) {
            throw new SalesException('Selected unit does not exist or is inactive.');
        }

        $setting = ProductUnitSetting::query()
            ->where('company_id', $companyId)
            ->where('product_id', $product->id)
            ->first();

        if ($setting !== null && $setting->stock_unit_id !== null) {
            $stockUnit = Unit::with('category')->find($setting->stock_unit_id);

            if ($stockUnit === null || ! $stockUnit->is_active) {
                throw new SalesException("Configured stock unit for {$product->code} is missing or inactive.");
            }

            return $stockUnit;
        }

        if ($lineUnit->category?->is_convertible !== true) {
            throw new SalesException(
                "{$lineUnit->code} is a packaging unit — configure a stock unit and conversion for {$product->code} in Product Unit Settings first.",
            );
        }

        $establishedUnitId = $this->establishedStockUnitId($companyId, $product->id, $ignoreSalesOrderId);

        if ($establishedUnitId !== null && $establishedUnitId !== $lineUnit->id) {
            $established = Unit::find($establishedUnitId);
            $establishedCode = $established?->code ?? (string) $establishedUnitId;

            throw new SalesException(
                "Unit drift refused for {$product->code}: prior records use {$establishedCode}, not {$lineUnit->code}. Configure Product Unit Settings first.",
            );
        }

        return $lineUnit;
    }

    /**
     * Live stock availability preview for a product (and optional variant):
     * `available = on_hand − reserved` company-wide and per godown/location.
     *
     * @return array{
     *     on_hand: float,
     *     reserved: float,
     *     available: float,
     *     addresses: array<int, array{
     *         godown_id: int,
     *         godown_code: string,
     *         godown_name: string,
     *         location_id: int|null,
     *         location_code: string|null,
     *         location_name: string|null,
     *         on_hand: float,
     *         reserved: float,
     *         available: float,
     *     }>
     * }
     */
    public function availabilityPreview(int $companyId, int $productId, ?int $variantId = null): array
    {
        $onHand = $this->stockPosting->onHand($companyId, $productId, $variantId);
        $reserved = $this->stockPosting->reserved($companyId, $productId, $variantId);
        $available = round($onHand - $reserved, self::PRECISION);

        $balances = StockBalance::query()
            ->forCompany($companyId)
            ->where('product_id', $productId)
            ->where('product_variant_id', $variantId)
            ->with(['godown:id,code,name', 'location:id,code,name'])
            ->orderBy('godown_id')
            ->orderBy('location_id')
            ->get()
            ->filter(fn (StockBalance $b): bool => (float) $b->quantity > 0 || (float) $b->reserved > 0)
            ->values();

        $addresses = $balances->map(function (StockBalance $balance): array {
            $addrOnHand = round((float) $balance->quantity, self::PRECISION);
            $addrReserved = round((float) $balance->reserved, self::PRECISION);

            return [
                'godown_id' => (int) $balance->godown_id,
                'godown_code' => (string) ($balance->godown?->code ?? ''),
                'godown_name' => (string) ($balance->godown?->name ?? ''),
                'location_id' => $balance->location_id !== null ? (int) $balance->location_id : null,
                'location_code' => $balance->location?->code,
                'location_name' => $balance->location?->name,
                'on_hand' => $addrOnHand,
                'reserved' => $addrReserved,
                'available' => round($addrOnHand - $addrReserved, self::PRECISION),
            ];
        })->all();

        return [
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'available' => $available,
            'addresses' => $addresses,
        ];
    }

    /**
     * Create a new draft Sales Order with validated line items.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SalesException
     */
    public function create(array $data, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($data, $actor): SalesOrder {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id ?? 0);

            if ($companyId <= 0) {
                throw new SalesException('Company context is required to create a sales order.');
            }

            $customer = $this->requireActiveCustomer($companyId, (int) ($data['customer_id'] ?? 0));
            $branchId = $this->optionalActiveBranchId($companyId, $data['branch_id'] ?? null);
            $soNumber = $this->resolveSoNumber($companyId, $data['so_number'] ?? null);

            if (! isset($data['order_date']) || trim((string) $data['order_date']) === '') {
                throw new SalesException('Order date is required.');
            }

            $lines = $this->validateLines($companyId, (array) ($data['items'] ?? []));

            $so = SalesOrder::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'so_number' => $soNumber,
                'customer_id' => $customer->id,
                'customer_po_no' => $this->nullableTrimmed($data['customer_po_no'] ?? null),
                'order_date' => $data['order_date'],
                'requested_delivery_date' => $this->nullableDate($data['requested_delivery_date'] ?? null),
                'status' => SalesOrder::STATUS_DRAFT,
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
                'created_by' => $actor->id,
            ]);

            $this->insertLines($so, $lines);

            // Phase 28.2 — advisory metering only.
            app(UsageMeterService::class)->increment(
                $companyId,
                UsageMeterService::METRIC_ORDERS_TODAY,
            );

            return $so->load('items');
        });
    }

    /**
     * Update a draft Sales Order and replace its line items.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SalesException
     */
    public function update(SalesOrder $so, array $data, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($so, $data): SalesOrder {
            $so = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            if ($so->status !== SalesOrder::STATUS_DRAFT) {
                throw new SalesException("Only draft sales orders can be edited (current status: {$so->status}).");
            }

            $companyId = (int) $so->company_id;
            $customer = $this->requireActiveCustomer($companyId, (int) ($data['customer_id'] ?? $so->customer_id));
            $branchId = array_key_exists('branch_id', $data)
                ? $this->optionalActiveBranchId($companyId, $data['branch_id'])
                : $so->branch_id;

            $soNumber = array_key_exists('so_number', $data) && trim((string) $data['so_number']) !== ''
                ? $this->resolveSoNumber($companyId, $data['so_number'], $so->id)
                : $so->so_number;

            $orderDate = $data['order_date'] ?? $so->order_date;
            if ($orderDate === null || trim((string) $orderDate) === '') {
                throw new SalesException('Order date is required.');
            }

            $lines = $this->validateLines($companyId, (array) ($data['items'] ?? []), $so->id);

            $so->update([
                'branch_id' => $branchId,
                'so_number' => $soNumber,
                'customer_id' => $customer->id,
                'customer_po_no' => array_key_exists('customer_po_no', $data)
                    ? $this->nullableTrimmed($data['customer_po_no'])
                    : $so->customer_po_no,
                'order_date' => $orderDate,
                'requested_delivery_date' => array_key_exists('requested_delivery_date', $data)
                    ? $this->nullableDate($data['requested_delivery_date'])
                    : $so->requested_delivery_date,
                'notes' => array_key_exists('notes', $data) ? $this->nullableTrimmed($data['notes']) : $so->notes,
            ]);

            $so->items()->delete();
            $this->insertLines($so, $lines);

            return $so->fresh('items');
        });
    }

    /**
     * Confirm a draft Sales Order (`draft` → `confirmed`).
     *
     * @throws SalesException
     */
    public function confirm(SalesOrder $so, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($so, $actor): SalesOrder {
            $so = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            if ($so->status !== SalesOrder::STATUS_DRAFT) {
                throw new SalesException("Sales order {$so->so_number} cannot be confirmed from status '{$so->status}'.");
            }

            if (! $so->items()->exists()) {
                throw new SalesException('A sales order must have at least one line item before confirmation.');
            }

            $so->forceFill([
                'status' => SalesOrder::STATUS_CONFIRMED,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ])->save();

            return $so->fresh('items');
        });
    }

    /**
     * Short-close a Sales Order (`confirmed|partially_dispatched` → `closed`).
     *
     * Refuses if draft dispatches exist or any sales allocations still hold
     * unconsumed reservations (no silent side-effects — operator releases first).
     *
     * @throws SalesException
     */
    public function close(SalesOrder $so, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($so, $actor): SalesOrder {
            $so = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            if (! in_array($so->status, [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Sales order {$so->so_number} cannot be closed from status '{$so->status}'.");
            }

            if ($so->dispatches()->where('status', Dispatch::STATUS_DRAFT)->exists()) {
                throw new SalesException("Sales order {$so->so_number} has draft dispatches — post or delete them before closing.");
            }

            $activeAllocations = $so->allocations()
                ->whereIn('status', [SalesAllocation::STATUS_ACTIVE, SalesAllocation::STATUS_PARTIALLY_DISPATCHED])
                ->lockForUpdate()
                ->get();

            $remainingAllocated = $activeAllocations->sum(fn (SalesAllocation $a): float => $a->remainingQuantity());

            if ($remainingAllocated > 0) {
                throw new SalesException(sprintf(
                    'Sales order %s still has %s in active stock allocations — release them before closing.',
                    $so->so_number,
                    $this->fmt($remainingAllocated),
                ));
            }

            $so->forceFill([
                'status' => SalesOrder::STATUS_CLOSED,
                'closed_by' => $actor->id,
                'closed_at' => now(),
            ])->save();

            $so->items()
                ->whereIn('status', [SalesOrderItem::STATUS_OPEN, SalesOrderItem::STATUS_PARTIALLY_DISPATCHED])
                ->update(['status' => SalesOrderItem::STATUS_CLOSED]);

            return $so->fresh('items');
        });
    }

    /**
     * Cancel a Sales Order (`draft|confirmed` → `cancelled`).
     *
     * Blocked if any draft or posted dispatches exist, if any active
     * allocations remain, or if any production requirement is already linked
     * to or fulfilled by Phase 9 production. Pending production requirements
     * are cancelled cleanly alongside the order.
     *
     * @throws SalesException
     */
    public function cancel(SalesOrder $so, User $actor): SalesOrder
    {
        return DB::transaction(function () use ($so, $actor): SalesOrder {
            $so = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            if (! in_array($so->status, [SalesOrder::STATUS_DRAFT, SalesOrder::STATUS_CONFIRMED], true)) {
                throw new SalesException("Sales order {$so->so_number} cannot be cancelled from status '{$so->status}'.");
            }

            if ($so->dispatches()->exists() || $so->items()->where('dispatched_stock_quantity', '>', 0)->exists()) {
                throw new SalesException("Sales order {$so->so_number} already has dispatches and cannot be cancelled — close it instead.");
            }

            $activeAllocations = $so->allocations()
                ->whereIn('status', [SalesAllocation::STATUS_ACTIVE, SalesAllocation::STATUS_PARTIALLY_DISPATCHED])
                ->lockForUpdate()
                ->get();

            $remainingAllocated = $activeAllocations->sum(fn (SalesAllocation $a): float => $a->remainingQuantity());

            if ($remainingAllocated > 0) {
                throw new SalesException("Sales order {$so->so_number} has active stock allocations — release them before cancelling.");
            }

            $linkedRequirements = $so->productionRequirements()
                ->where(function ($query): void {
                    $query->whereIn('status', [
                        SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
                        SalesProductionRequirement::STATUS_FULFILLED,
                    ])->orWhereNotNull('production_order_id');
                })
                ->exists();

            if ($linkedRequirements) {
                throw new SalesException("Sales order {$so->so_number} has production requirements linked to manufacturing orders and cannot be cancelled.");
            }

            $so->productionRequirements()
                ->where('status', SalesProductionRequirement::STATUS_PENDING)
                ->update(['status' => SalesProductionRequirement::STATUS_CANCELLED]);

            $so->forceFill([
                'status' => SalesOrder::STATUS_CANCELLED,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
            ])->save();

            $so->items()->update(['status' => SalesOrderItem::STATUS_CANCELLED]);

            return $so->fresh('items');
        });
    }

    /**
     * Soft-delete a draft Sales Order with no child records.
     * `so_number` stays permanently reserved in `unique(['company_id', 'so_number'])`.
     *
     * @throws SalesException
     */
    public function delete(SalesOrder $so): void
    {
        DB::transaction(function () use ($so): void {
            $so = SalesOrder::query()->whereKey($so->id)->lockForUpdate()->firstOrFail();

            if ($so->status !== SalesOrder::STATUS_DRAFT) {
                throw new SalesException("Only draft sales orders can be deleted (current status: {$so->status}).");
            }

            if ($so->hasChildren()) {
                throw new SalesException("Sales order {$so->so_number} has allocations, production requirements, or dispatches and cannot be deleted.");
            }

            $so->delete();
        });
    }

    /**
     * Recompute line-level and header-level dispatch progress statuses.
     */
    public function refreshDispatchProgress(SalesOrder $so): SalesOrder
    {
        $items = $so->items()->get();

        $allDispatched = $items->isNotEmpty();
        $anyDispatched = false;

        foreach ($items as $item) {
            $orderedStock = round((float) $item->stock_quantity, self::PRECISION);
            $dispatched = round((float) $item->dispatched_stock_quantity, self::PRECISION);

            if ($dispatched > 0) {
                $anyDispatched = true;
            }

            if ($dispatched < $orderedStock) {
                $allDispatched = false;
            }

            if (! in_array($item->status, [SalesOrderItem::STATUS_CLOSED, SalesOrderItem::STATUS_CANCELLED], true)) {
                $nextLineStatus = match (true) {
                    $dispatched >= $orderedStock => SalesOrderItem::STATUS_DISPATCHED,
                    $dispatched > 0 => SalesOrderItem::STATUS_PARTIALLY_DISPATCHED,
                    default => SalesOrderItem::STATUS_OPEN,
                };

                if ($item->status !== $nextLineStatus) {
                    $item->forceFill(['status' => $nextLineStatus])->save();
                }
            }
        }

        if (! in_array($so->status, [SalesOrder::STATUS_CLOSED, SalesOrder::STATUS_CANCELLED], true)) {
            $nextStatus = match (true) {
                $allDispatched => SalesOrder::STATUS_DISPATCHED,
                $anyDispatched => SalesOrder::STATUS_PARTIALLY_DISPATCHED,
                default => SalesOrder::STATUS_CONFIRMED,
            };

            if ($so->status !== $nextStatus) {
                $so->forceFill(['status' => $nextStatus])->save();
            }
        }

        return $so->fresh('items');
    }

    // ------------------------------------------------------------- internals

    private function establishedStockUnitId(int $companyId, int $productId, ?int $ignoreSalesOrderId = null): ?int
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
            ->orderByDesc('id')
            ->value('unit_id');

        if ($poUnitId !== null) {
            return (int) $poUnitId;
        }

        $dispatchUnitId = DispatchItem::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->whereNotNull('stock_unit_id')
            ->orderByDesc('id')
            ->value('stock_unit_id');

        if ($dispatchUnitId !== null) {
            return (int) $dispatchUnitId;
        }

        $soUnitId = SalesOrderItem::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->when($ignoreSalesOrderId !== null, fn ($q) => $q->where('sales_order_id', '!=', $ignoreSalesOrderId))
            ->whereNotNull('stock_unit_id')
            ->orderByDesc('id')
            ->value('stock_unit_id');

        return $soUnitId !== null ? (int) $soUnitId : null;
    }

    private function requireActiveCustomer(int $companyId, int $customerId): Customer
    {
        $customer = Customer::query()
            ->where('id', $customerId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();

        if ($customer === null) {
            throw new SalesException('Selected customer is missing, inactive, or belongs to another company.');
        }

        return $customer;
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
            throw new SalesException('Selected branch is missing, inactive, or belongs to another company.');
        }

        return $id;
    }

    private function resolveSoNumber(int $companyId, mixed $requested, ?int $ignoreSoId = null): string
    {
        $number = strtoupper(trim((string) ($requested ?? '')));

        if ($number !== '') {
            $exists = SalesOrder::withTrashed()
                ->where('company_id', $companyId)
                ->where('so_number', $number)
                ->when($ignoreSoId !== null, fn ($q) => $q->where('id', '!=', $ignoreSoId))
                ->exists();

            if ($exists) {
                throw new SalesException("Sales order number {$number} already exists in this company.");
            }

            return $number;
        }

        $next = (int) SalesOrder::withTrashed()
            ->where('company_id', $companyId)
            ->max('id') + 1;

        do {
            $candidate = 'SO-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (
            SalesOrder::withTrashed()
                ->where('company_id', $companyId)
                ->where('so_number', $candidate)
                ->exists()
        );

        return $candidate;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array<int, array<string, mixed>>
     */
    private function validateLines(int $companyId, array $rawLines, ?int $ignoreSoId = null): array
    {
        if ($rawLines === []) {
            throw new SalesException('A sales order must contain at least one line item.');
        }

        $validated = [];

        foreach (array_values($rawLines) as $index => $line) {
            $lineNo = $index + 1;

            $product = Product::query()
                ->where('id', (int) ($line['product_id'] ?? 0))
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($product === null) {
                throw new SalesException("Line {$lineNo}: selected product is missing, inactive, or belongs to another company.");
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
                    throw new SalesException("Line {$lineNo}: selected variant is invalid or inactive for {$product->code}.");
                }
            }

            $unit = Unit::query()
                ->where('id', (int) ($line['unit_id'] ?? 0))
                ->where('is_active', true)
                ->first();

            if ($unit === null) {
                throw new SalesException("Line {$lineNo}: selected unit is missing or inactive.");
            }

            $orderedQty = round((float) ($line['ordered_quantity'] ?? 0), self::PRECISION);

            if ($orderedQty <= 0) {
                throw new SalesException("Line {$lineNo}: ordered quantity must be greater than zero.");
            }

            $stockUnit = $this->resolveStockUnit($companyId, $product, $unit->id, $ignoreSoId);
            $stockQuantity = $this->converter->convert($orderedQty, $unit, $stockUnit, $product);

            if ($stockQuantity <= 0) {
                throw new SalesException("Line {$lineNo}: converted stock quantity must be greater than zero.");
            }

            $validated[] = [
                'company_id' => $companyId,
                'line_no' => $lineNo,
                'product_id' => $product->id,
                'product_variant_id' => $variantId,
                'unit_id' => $unit->id,
                'stock_unit_id' => $stockUnit->id,
                'ordered_quantity' => $orderedQty,
                'stock_quantity' => $stockQuantity,
                'dispatched_stock_quantity' => 0,
                'requested_delivery_date' => $this->nullableDate($line['requested_delivery_date'] ?? null),
                'instructions' => $this->nullableTrimmed($line['instructions'] ?? null),
                'status' => SalesOrderItem::STATUS_OPEN,
            ];
        }

        return $validated;
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function insertLines(SalesOrder $so, array $lines): void
    {
        foreach ($lines as $line) {
            $so->items()->create($line);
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

    private function nullableDate(mixed $value): ?string
    {
        $trimmed = $this->nullableTrimmed($value);

        return $trimmed === null ? null : $trimmed;
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, self::PRECISION, '.', ''), '0'), '.');
    }
}
