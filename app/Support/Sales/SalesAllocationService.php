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

use App\Models\Godown;
use App\Models\Location;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use App\Support\Units\UnitConverter;
use Illuminate\Support\Facades\DB;

/**
 * Sales stock allocation & release service (PLAN Phase 8, doc §10.1).
 *
 * Delegates all reservation ledger/balance writes to
 * {@see StockPostingService::reserve()} and {@see StockPostingService::release()}
 * inside one transaction alongside row-level locks on the SO and SO item.
 */
class SalesAllocationService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly StockPostingService $stockPosting,
        private readonly UnitConverter $converter,
    ) {}

    /**
     * Reserve stock at a specific `(godown_id, location_id)` for a confirmed SO line.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SalesException
     * @throws InventoryException
     */
    public function allocate(SalesOrderItem $item, array $data, User $actor): SalesAllocation
    {
        return DB::transaction(function () use ($item, $data, $actor): SalesAllocation {
            $so = SalesOrder::query()
                ->whereKey($item->sales_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedItem = SalesOrderItem::query()
                ->whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($so->status, [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Sales order {$so->so_number} must be confirmed before allocating stock (current status: {$so->status}).");
            }

            if (! in_array($lockedItem->status, [SalesOrderItem::STATUS_OPEN, SalesOrderItem::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Line {$lockedItem->line_no} is '{$lockedItem->status}' and cannot be allocated.");
            }

            $companyId = (int) $so->company_id;
            $godownId = (int) ($data['godown_id'] ?? 0);

            $godownOk = Godown::query()
                ->where('id', $godownId)
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->exists();

            if (! $godownOk) {
                throw new SalesException('Selected godown is missing, inactive, or belongs to another company.');
            }

            $locationId = isset($data['location_id']) && $data['location_id'] !== ''
                ? (int) $data['location_id']
                : null;

            if ($locationId !== null) {
                $locationOk = Location::query()
                    ->where('id', $locationId)
                    ->where('company_id', $companyId)
                    ->where('godown_id', $godownId)
                    ->where('is_active', true)
                    ->exists();

                if (! $locationOk) {
                    throw new SalesException('Selected location does not belong to the chosen godown or is inactive.');
                }
            }

            $stockUnit = Unit::with('category')
                ->where('id', $lockedItem->stock_unit_id)
                ->where('is_active', true)
                ->first();

            if ($stockUnit === null) {
                throw new SalesException('Line stock unit is missing or inactive.');
            }

            $rawQuantity = (float) ($data['quantity'] ?? 0);

            if (isset($data['unit_id']) && $data['unit_id'] !== '') {
                $entryUnit = Unit::with('category')
                    ->where('id', (int) $data['unit_id'])
                    ->where('is_active', true)
                    ->first();

                if ($entryUnit === null) {
                    throw new SalesException('Selected allocation unit is missing or inactive.');
                }

                $stockQty = $this->converter->convert($rawQuantity, $entryUnit, $stockUnit, $lockedItem->product);
            } else {
                $stockQty = round($rawQuantity, self::PRECISION);
            }

            if ($stockQty <= 0) {
                throw new SalesException('Allocation quantity must be greater than zero.');
            }

            $lockedItem->unsetRelation('allocations');
            $remainingToAllocate = $lockedItem->remainingToAllocate();

            if ($stockQty > $remainingToAllocate) {
                throw new SalesException(sprintf(
                    'Cannot allocate %s on line %d: only %s remaining to allocate.',
                    $this->fmt($stockQty),
                    $lockedItem->line_no,
                    $this->fmt($remainingToAllocate),
                ));
            }

            $note = $this->nullableTrimmed($data['note'] ?? null)
                ?? "Allocated to {$so->so_number} line {$lockedItem->line_no}";

            $movement = $this->stockPosting->reserve([
                'company_id' => $companyId,
                'product_id' => $lockedItem->product_id,
                'product_variant_id' => $lockedItem->product_variant_id,
                'godown_id' => $godownId,
                'location_id' => $locationId,
                'quantity' => $stockQty,
                'reference' => $so->so_number,
                'note' => $note,
                'user_id' => $actor->id,
            ]);

            return SalesAllocation::create([
                'company_id' => $companyId,
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $lockedItem->id,
                'product_id' => $lockedItem->product_id,
                'product_variant_id' => $lockedItem->product_variant_id,
                'stock_unit_id' => $lockedItem->stock_unit_id,
                'godown_id' => $godownId,
                'location_id' => $locationId,
                'allocated_stock_quantity' => $stockQty,
                'dispatched_stock_quantity' => 0,
                'released_stock_quantity' => 0,
                'status' => SalesAllocation::STATUS_ACTIVE,
                'reserve_movement_id' => $movement->id,
                'allocated_by' => $actor->id,
                'allocated_at' => now(),
                'note' => $this->nullableTrimmed($data['note'] ?? null),
            ]);
        });
    }

    /**
     * Release all or part of an active allocation back to available stock.
     *
     * @throws SalesException
     * @throws InventoryException
     */
    public function release(SalesAllocation $allocation, float $stockQuantity, User $actor, ?string $note = null): SalesAllocation
    {
        return DB::transaction(function () use ($allocation, $stockQuantity, $actor, $note): SalesAllocation {
            $lockedAllocation = SalesAllocation::query()
                ->whereKey($allocation->id)
                ->lockForUpdate()
                ->firstOrFail();

            SalesOrderItem::query()
                ->whereKey($lockedAllocation->sales_order_item_id)
                ->lockForUpdate()
                ->firstOrFail();

            $so = $lockedAllocation->salesOrder;
            $qty = round($stockQuantity, self::PRECISION);

            if ($qty <= 0) {
                throw new SalesException('Release quantity must be greater than zero.');
            }

            $remaining = $lockedAllocation->remainingQuantity();

            if ($qty > $remaining) {
                throw new SalesException(sprintf(
                    'Cannot release %s: only %s remains active on this allocation.',
                    $this->fmt($qty),
                    $this->fmt($remaining),
                ));
            }

            $this->stockPosting->release([
                'company_id' => $lockedAllocation->company_id,
                'product_id' => $lockedAllocation->product_id,
                'product_variant_id' => $lockedAllocation->product_variant_id,
                'godown_id' => $lockedAllocation->godown_id,
                'location_id' => $lockedAllocation->location_id,
                'quantity' => $qty,
                'reference' => $so->so_number,
                'note' => $this->nullableTrimmed($note) ?? "Released from {$so->so_number}",
                'user_id' => $actor->id,
            ]);

            $newReleased = round((float) $lockedAllocation->released_stock_quantity + $qty, self::PRECISION);
            $dispatched = round((float) $lockedAllocation->dispatched_stock_quantity, self::PRECISION);
            $newRemaining = max(
                0.0,
                round((float) $lockedAllocation->allocated_stock_quantity - $dispatched - $newReleased, self::PRECISION),
            );

            $nextStatus = match (true) {
                $newRemaining === 0.0 && $dispatched > 0 => SalesAllocation::STATUS_DISPATCHED,
                $newRemaining === 0.0 && $dispatched === 0.0 => SalesAllocation::STATUS_RELEASED,
                $newRemaining > 0 && $dispatched > 0 => SalesAllocation::STATUS_PARTIALLY_DISPATCHED,
                default => SalesAllocation::STATUS_ACTIVE,
            };

            $lockedAllocation->forceFill([
                'released_stock_quantity' => $newReleased,
                'released_by' => $actor->id,
                'released_at' => now(),
                'status' => $nextStatus,
            ])->save();

            return $lockedAllocation->fresh();
        });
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
