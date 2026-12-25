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
use App\Models\Godown;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use App\Support\Units\PackageException;
use App\Support\Units\PackageService;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;
use Illuminate\Support\Facades\DB;

/**
 * Sales dispatch drafting, posting, allocation consumption, package issue, and
 * stock posting (PLAN Phase 8, doc §10.1).
 *
 * Never mutates `stock_balances` or `stock_movements` directly — every
 * allocated consumption releases via {@see StockPostingService::release()}
 * BEFORE outward issue via {@see StockPostingService::issue()}, and physical
 * packages issue via {@see PackageService::partialIssue()}, all inside ONE
 * atomic `DB::transaction()`.
 */
class DispatchService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly StockPostingService $stockPosting,
        private readonly PackageService $packages,
        private readonly UnitConverter $converter,
        private readonly SalesOrderService $salesOrders,
    ) {}

    /**
     * Stage a draft dispatch against a confirmed/partially-dispatched Sales Order.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SalesException
     * @throws UnitConversionException
     */
    public function createDraft(array $data, User $actor): Dispatch
    {
        return DB::transaction(function () use ($data, $actor): Dispatch {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id ?? 0);

            if ($companyId <= 0) {
                throw new SalesException('Company context is required to create a dispatch.');
            }

            $so = SalesOrder::query()
                ->where('id', (int) ($data['sales_order_id'] ?? 0))
                ->where('company_id', $companyId)
                ->first();

            if ($so === null) {
                throw new SalesException('Selected sales order does not exist in this company.');
            }

            if (! in_array($so->status, [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Sales order {$so->so_number} must be confirmed or partially dispatched before creating a dispatch.");
            }

            $customerId = (int) ($data['customer_id'] ?? $so->customer_id);
            $customer = Customer::query()
                ->where('id', $customerId)
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->first();

            if ($customer === null) {
                throw new SalesException('Selected customer is missing, inactive, or belongs to another company.');
            }

            if ($customer->id !== (int) $so->customer_id) {
                throw new SalesException("Customer {$customer->code} does not match sales order {$so->so_number}.");
            }

            $branchId = $this->optionalActiveBranchId($companyId, $data['branch_id'] ?? null);
            $dispatchNumber = $this->resolveDispatchNumber($companyId, $data['dispatch_number'] ?? null);

            if (! isset($data['dispatch_date']) || trim((string) $data['dispatch_date']) === '') {
                throw new SalesException('Dispatch date is required.');
            }

            $rawItems = array_values((array) ($data['items'] ?? []));

            if ($rawItems === []) {
                throw new SalesException('A dispatch must contain at least one line item.');
            }

            $dispatch = Dispatch::create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'dispatch_number' => $dispatchNumber,
                'sales_order_id' => $so->id,
                'customer_id' => $customer->id,
                'dispatch_date' => $data['dispatch_date'],
                'delivery_reference' => $this->nullableTrimmed($data['delivery_reference'] ?? null),
                'vehicle_no' => $this->nullableTrimmed($data['vehicle_no'] ?? null),
                'status' => Dispatch::STATUS_DRAFT,
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
                'dispatched_by' => $actor->id,
            ]);

            $perSoItemTotal = [];
            $perSoItemUnallocatedTotal = [];
            $perAllocationTotal = [];
            $perPackageTotal = [];

            foreach ($rawItems as $index => $line) {
                $lineNo = $index + 1;

                $soItem = SalesOrderItem::query()
                    ->with(['product', 'stockUnit'])
                    ->where('id', (int) ($line['sales_order_item_id'] ?? 0))
                    ->where('company_id', $companyId)
                    ->where('sales_order_id', $so->id)
                    ->first();

                if ($soItem === null) {
                    throw new SalesException("Line {$lineNo}: sales order item does not belong to SO {$so->so_number}.");
                }

                if (! in_array($soItem->status, [SalesOrderItem::STATUS_OPEN, SalesOrderItem::STATUS_PARTIALLY_DISPATCHED], true)) {
                    throw new SalesException("Line {$lineNo}: sales order line {$soItem->line_no} is '{$soItem->status}' and cannot be dispatched.");
                }

                $unitId = (int) ($line['unit_id'] ?? $soItem->unit_id);
                $unit = Unit::with('category')
                    ->where('id', $unitId)
                    ->where('is_active', true)
                    ->first();

                if ($unit === null) {
                    throw new SalesException("Line {$lineNo}: selected unit is missing or inactive.");
                }

                $stockUnit = $soItem->stockUnit;

                if ($stockUnit === null || ! $stockUnit->is_active) {
                    throw new SalesException("Line {$lineNo}: stock unit is missing or inactive.");
                }

                $dispatchedQty = round((float) ($line['dispatched_quantity'] ?? 0), self::PRECISION);

                if ($dispatchedQty <= 0) {
                    throw new SalesException("Line {$lineNo}: dispatched quantity must be greater than zero.");
                }

                $stockQty = $this->converter->convert($dispatchedQty, $unit, $stockUnit, $soItem->product);

                if ($stockQty <= 0) {
                    throw new SalesException("Line {$lineNo}: converted stock quantity must be greater than zero.");
                }

                $godownId = (int) ($line['godown_id'] ?? 0);
                $godownOk = Godown::query()
                    ->where('id', $godownId)
                    ->where('company_id', $companyId)
                    ->where('is_active', true)
                    ->exists();

                if (! $godownOk) {
                    throw new SalesException("Line {$lineNo}: selected godown is missing, inactive, or belongs to another company.");
                }

                $locationId = isset($line['location_id']) && $line['location_id'] !== ''
                    ? (int) $line['location_id']
                    : null;

                if ($locationId !== null) {
                    $locationOk = Location::query()
                        ->where('id', $locationId)
                        ->where('company_id', $companyId)
                        ->where('godown_id', $godownId)
                        ->where('is_active', true)
                        ->exists();

                    if (! $locationOk) {
                        throw new SalesException("Line {$lineNo}: selected location does not belong to the chosen godown or is inactive.");
                    }
                }

                $allocation = null;
                $allocationId = isset($line['sales_allocation_id']) && $line['sales_allocation_id'] !== ''
                    ? (int) $line['sales_allocation_id']
                    : null;

                if ($allocationId !== null) {
                    $allocation = SalesAllocation::query()
                        ->where('id', $allocationId)
                        ->where('company_id', $companyId)
                        ->where('sales_order_item_id', $soItem->id)
                        ->first();

                    if ($allocation === null) {
                        throw new SalesException("Line {$lineNo}: selected sales allocation does not belong to SO line {$soItem->line_no}.");
                    }

                    if (! in_array($allocation->status, [SalesAllocation::STATUS_ACTIVE, SalesAllocation::STATUS_PARTIALLY_DISPATCHED], true)) {
                        throw new SalesException("Line {$lineNo}: selected sales allocation is '{$allocation->status}' and cannot be dispatched.");
                    }

                    if ((int) $allocation->godown_id !== $godownId || $allocation->location_id !== $locationId) {
                        throw new SalesException("Line {$lineNo}: godown/location must match the selected sales allocation address.");
                    }
                }

                $package = null;
                $packageId = isset($line['inventory_package_id']) && $line['inventory_package_id'] !== ''
                    ? (int) $line['inventory_package_id']
                    : null;

                if ($packageId !== null) {
                    $package = InventoryPackage::query()
                        ->where('id', $packageId)
                        ->where('company_id', $companyId)
                        ->first();

                    if ($package === null) {
                        throw new SalesException("Line {$lineNo}: selected package does not exist in this company.");
                    }

                    if (! $package->isOpen()) {
                        throw new SalesException("Line {$lineNo}: package {$package->package_code} is {$package->status} — only open packages can be dispatched.");
                    }

                    if ((int) $package->product_id !== (int) $soItem->product_id
                        || $package->product_variant_id !== $soItem->product_variant_id
                        || (int) $package->godown_id !== $godownId
                        || $package->location_id !== $locationId
                        || (int) $package->stock_unit_id !== (int) $soItem->stock_unit_id
                    ) {
                        throw new SalesException("Line {$lineNo}: package {$package->package_code} does not match the product, variant, unit, or storage address.");
                    }
                }

                // Aggregate multi-line capacity guards across sibling lines in the same draft
                $perSoItemTotal[$soItem->id] = round(($perSoItemTotal[$soItem->id] ?? 0.0) + $stockQty, self::PRECISION);

                if ($perSoItemTotal[$soItem->id] > $soItem->remainingToDispatch()) {
                    throw new SalesException(sprintf(
                        'Line %d: total dispatch quantity (%s) exceeds SO line %d remaining quantity (%s).',
                        $lineNo,
                        $this->fmt($perSoItemTotal[$soItem->id]),
                        $soItem->line_no,
                        $this->fmt($soItem->remainingToDispatch()),
                    ));
                }

                if ($allocation !== null) {
                    $perAllocationTotal[$allocation->id] = round(($perAllocationTotal[$allocation->id] ?? 0.0) + $stockQty, self::PRECISION);

                    if ($perAllocationTotal[$allocation->id] > $allocation->remainingQuantity()) {
                        throw new SalesException(sprintf(
                            'Line %d: total quantity (%s) exceeds remaining allocation quantity (%s).',
                            $lineNo,
                            $this->fmt($perAllocationTotal[$allocation->id]),
                            $this->fmt($allocation->remainingQuantity()),
                        ));
                    }
                } else {
                    $perSoItemUnallocatedTotal[$soItem->id] = round(($perSoItemUnallocatedTotal[$soItem->id] ?? 0.0) + $stockQty, self::PRECISION);

                    if ($perSoItemUnallocatedTotal[$soItem->id] > $soItem->unallocatedRemainingToDispatch()) {
                        throw new SalesException(sprintf(
                            'Line %d: unallocated dispatch quantity (%s) exceeds unallocated remaining SO line %d quantity (%s).',
                            $lineNo,
                            $this->fmt($perSoItemUnallocatedTotal[$soItem->id]),
                            $soItem->line_no,
                            $this->fmt($soItem->unallocatedRemainingToDispatch()),
                        ));
                    }
                }

                if ($package !== null) {
                    $perPackageTotal[$package->id] = round(($perPackageTotal[$package->id] ?? 0.0) + $stockQty, self::PRECISION);
                    $pkgAvailable = round((float) $package->available_quantity, self::PRECISION);

                    if ($perPackageTotal[$package->id] > $pkgAvailable) {
                        throw new SalesException(sprintf(
                            'Line %d: total quantity (%s) exceeds package %s available quantity (%s).',
                            $lineNo,
                            $this->fmt($perPackageTotal[$package->id]),
                            $package->package_code,
                            $this->fmt($pkgAvailable),
                        ));
                    }
                }

                $dispatch->items()->create([
                    'company_id' => $companyId,
                    'sales_order_item_id' => $soItem->id,
                    'sales_allocation_id' => $allocation?->id,
                    'line_no' => $lineNo,
                    'product_id' => $soItem->product_id,
                    'product_variant_id' => $soItem->product_variant_id,
                    'unit_id' => $unit->id,
                    'stock_unit_id' => $soItem->stock_unit_id,
                    'dispatched_quantity' => $dispatchedQty,
                    'stock_quantity' => $stockQty,
                    'godown_id' => $godownId,
                    'location_id' => $locationId,
                    'inventory_package_id' => $package?->id,
                    'note' => $this->nullableTrimmed($line['note'] ?? null),
                ]);
            }

            return $dispatch->load('items');
        });
    }

    /**
     * Post a draft dispatch: lock all affected records in deterministic ID order,
     * release any consumed sales allocation BEFORE issuing stock, issue optional
     * physical packages, post outward stock ledger entries, and refresh SO progress.
     *
     * @throws SalesException
     * @throws InventoryException
     * @throws PackageException
     * @throws UnitConversionException
     */
    public function post(Dispatch $dispatch, User $actor): Dispatch
    {
        return DB::transaction(function () use ($dispatch, $actor): Dispatch {
            $dispatch = Dispatch::query()->whereKey($dispatch->id)->lockForUpdate()->firstOrFail();

            if ($dispatch->status !== Dispatch::STATUS_DRAFT) {
                throw new SalesException("Dispatch {$dispatch->dispatch_number} is already {$dispatch->status} and cannot be posted.");
            }

            $items = $dispatch->items()->with(['unit', 'stockUnit', 'product'])->orderBy('line_no')->get();

            if ($items->isEmpty()) {
                throw new SalesException("Dispatch {$dispatch->dispatch_number} has no line items.");
            }

            $so = SalesOrder::query()
                ->whereKey($dispatch->sales_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($so->status, [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Sales order {$so->so_number} is '{$so->status}' and cannot be dispatched.");
            }

            $soItemIds = $items->pluck('sales_order_item_id')->filter()->unique()->sort()->values()->all();
            $lockedSoItems = SalesOrderItem::query()
                ->with(['product', 'unit', 'stockUnit'])
                ->whereIn('id', $soItemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $allocationIds = $items->pluck('sales_allocation_id')->filter()->unique()->sort()->values()->all();
            $lockedAllocations = $allocationIds === []
                ? collect()
                : SalesAllocation::query()
                    ->whereIn('id', $allocationIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

            $packageIds = $items->pluck('inventory_package_id')->filter()->unique()->sort()->values()->all();
            $lockedPackages = $packageIds === []
                ? collect()
                : InventoryPackage::query()
                    ->whereIn('id', $packageIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

            foreach ($items as $item) {
                /** @var SalesOrderItem|null $soItem */
                $soItem = $lockedSoItems->get($item->sales_order_item_id);

                if ($soItem === null || (int) $soItem->sales_order_id !== (int) $so->id) {
                    throw new SalesException("Line {$item->line_no}: linked sales order item is invalid.");
                }

                if (! in_array($soItem->status, [SalesOrderItem::STATUS_OPEN, SalesOrderItem::STATUS_PARTIALLY_DISPATCHED], true)) {
                    throw new SalesException("Line {$item->line_no}: sales order line {$soItem->line_no} is '{$soItem->status}' and cannot be dispatched.");
                }

                $unit = $item->unit;
                $stockUnit = $item->stockUnit;

                if ($unit === null || ! $unit->is_active) {
                    throw new SalesException("Line {$item->line_no}: dispatch unit is missing or inactive.");
                }

                if ($stockUnit === null || ! $stockUnit->is_active) {
                    throw new SalesException("Line {$item->line_no}: stock unit is missing or inactive.");
                }

                $dispatchedQty = round((float) $item->dispatched_quantity, self::PRECISION);
                $stockQty = $this->converter->convert($dispatchedQty, $unit, $stockUnit, $item->product);

                if ($stockQty <= 0) {
                    throw new SalesException("Line {$item->line_no}: dispatched stock quantity must be greater than zero.");
                }

                // Guard 1: SO line total remaining capacity
                $remainingToDispatch = $soItem->remainingToDispatch();
                if ($stockQty > $remainingToDispatch) {
                    throw new SalesException(sprintf(
                        'Line %d: cannot dispatch %s — only %s remains open on SO line %d.',
                        $item->line_no,
                        $this->fmt($stockQty),
                        $this->fmt($remainingToDispatch),
                        $soItem->line_no,
                    ));
                }

                // Guard 2: Allocation consumption vs unallocated capacity
                if ($item->sales_allocation_id !== null) {
                    /** @var SalesAllocation|null $allocation */
                    $allocation = $lockedAllocations->get($item->sales_allocation_id);

                    if ($allocation === null
                        || (int) $allocation->sales_order_item_id !== (int) $soItem->id
                        || (int) $allocation->godown_id !== (int) $item->godown_id
                        || $allocation->location_id !== $item->location_id
                    ) {
                        throw new SalesException("Line {$item->line_no}: linked sales allocation no longer matches the SO line or address.");
                    }

                    if (! in_array($allocation->status, [SalesAllocation::STATUS_ACTIVE, SalesAllocation::STATUS_PARTIALLY_DISPATCHED], true)) {
                        throw new SalesException("Line {$item->line_no}: linked sales allocation is '{$allocation->status}'.");
                    }

                    if ($stockQty > $allocation->remainingQuantity()) {
                        throw new SalesException(sprintf(
                            'Line %d: cannot dispatch %s against allocation — only %s remains allocated.',
                            $item->line_no,
                            $this->fmt($stockQty),
                            $this->fmt($allocation->remainingQuantity()),
                        ));
                    }

                    // Release BEFORE outward issue in the same transaction so on-hand and
                    // reserved decrement together without breaching `after >= reserved`.
                    $this->stockPosting->release([
                        'company_id' => $dispatch->company_id,
                        'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id,
                        'godown_id' => $item->godown_id,
                        'location_id' => $item->location_id,
                        'quantity' => $stockQty,
                        'reference' => $dispatch->dispatch_number,
                        'note' => "Allocation consumed for dispatch {$dispatch->dispatch_number} ({$so->so_number})",
                        'user_id' => $actor->id,
                    ]);

                    $newDispatched = round((float) $allocation->dispatched_stock_quantity + $stockQty, self::PRECISION);
                    $newRemaining = max(
                        0.0,
                        round(
                            (float) $allocation->allocated_stock_quantity
                            - $newDispatched
                            - (float) $allocation->released_stock_quantity,
                            self::PRECISION,
                        ),
                    );

                    $allocation->forceFill([
                        'dispatched_stock_quantity' => $newDispatched,
                        'status' => $newRemaining === 0.0
                            ? SalesAllocation::STATUS_DISPATCHED
                            : SalesAllocation::STATUS_PARTIALLY_DISPATCHED,
                    ])->save();
                } else {
                    $unallocatedRemaining = $soItem->unallocatedRemainingToDispatch();
                    if ($stockQty > $unallocatedRemaining) {
                        throw new SalesException(sprintf(
                            'Line %d: unallocated dispatch quantity (%s) exceeds unallocated remaining capacity (%s) on SO line %d.',
                            $item->line_no,
                            $this->fmt($stockQty),
                            $this->fmt($unallocatedRemaining),
                            $soItem->line_no,
                        ));
                    }
                }

                // Guard 3: Optional physical package partial issue
                if ($item->inventory_package_id !== null) {
                    /** @var InventoryPackage|null $package */
                    $package = $lockedPackages->get($item->inventory_package_id);

                    if ($package === null
                        || (int) $package->company_id !== (int) $dispatch->company_id
                        || (int) $package->product_id !== (int) $item->product_id
                        || $package->product_variant_id !== $item->product_variant_id
                        || (int) $package->godown_id !== (int) $item->godown_id
                        || $package->location_id !== $item->location_id
                        || (int) $package->stock_unit_id !== (int) $item->stock_unit_id
                        || ! $package->isOpen()
                    ) {
                        throw new SalesException("Line {$item->line_no}: selected package is closed, moved, or no longer matches this dispatch line.");
                    }

                    $this->packages->partialIssue($package, $stockQty, $actor->id, $dispatch->dispatch_number);
                }

                // Ledger Outward Issue
                $movement = $this->stockPosting->issue([
                    'company_id' => $dispatch->company_id,
                    'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id,
                    'package_id' => $item->inventory_package_id,
                    'godown_id' => $item->godown_id,
                    'location_id' => $item->location_id,
                    'quantity' => $stockQty,
                    'reference' => $dispatch->dispatch_number,
                    'note' => $item->note ?? "Dispatch {$dispatch->dispatch_number} for {$so->so_number}",
                    'user_id' => $actor->id,
                ]);

                $item->forceFill([
                    'stock_movement_id' => $movement->id,
                    'stock_quantity' => $stockQty,
                ])->save();

                // Flush SO item dispatched total & clear cached allocations relation so
                // subsequent sibling DispatchItems on the same SO item recompute accurately.
                $soItem->forceFill([
                    'dispatched_stock_quantity' => round((float) $soItem->dispatched_stock_quantity + $stockQty, self::PRECISION),
                ])->save();
                $soItem->unsetRelation('allocations');
            }

            $this->salesOrders->refreshDispatchProgress($so);

            $dispatch->forceFill([
                'status' => Dispatch::STATUS_POSTED,
                'posted_by' => $actor->id,
                'posted_at' => now(),
            ])->save();

            return $dispatch->fresh(['items', 'salesOrder.items']);
        });
    }

    /**
     * Hard-delete a draft dispatch. Posted dispatches are immutable.
     *
     * @throws SalesException
     */
    public function destroy(Dispatch $dispatch): void
    {
        DB::transaction(function () use ($dispatch): void {
            $locked = Dispatch::query()->whereKey($dispatch->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== Dispatch::STATUS_DRAFT) {
                throw new SalesException("Dispatch {$locked->dispatch_number} is already posted and cannot be deleted.");
            }

            $locked->delete();
        });
    }

    // ------------------------------------------------------------- internals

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

    private function resolveDispatchNumber(int $companyId, mixed $requested): string
    {
        $number = strtoupper(trim((string) ($requested ?? '')));

        if ($number !== '') {
            $exists = Dispatch::query()
                ->where('company_id', $companyId)
                ->where('dispatch_number', $number)
                ->exists();

            if ($exists) {
                throw new SalesException("Dispatch number {$number} already exists in this company.");
            }

            return $number;
        }

        $next = (int) Dispatch::query()
            ->where('company_id', $companyId)
            ->max('id') + 1;

        do {
            $candidate = 'DSP-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (
            Dispatch::query()
                ->where('company_id', $companyId)
                ->where('dispatch_number', $candidate)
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
