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

use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 -> Phase 9 manufacturing shortfall boundary service (PLAN Phase 8).
 *
 * Records structured shortfall requests against confirmed SalesOrderItems so
 * Phase 9 Manufacturing can bind `production_orders` via `production_order_id`.
 */
class SalesProductionRequirementService
{
    public const PRECISION = 6;

    public function __construct(
        private readonly StockPostingService $stockPosting,
    ) {}

    /**
     * Record a production requirement snapshot against a confirmed SO line.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws SalesException
     */
    public function recordProductionRequirement(SalesOrderItem $item, array $data, User $actor): SalesProductionRequirement
    {
        return DB::transaction(function () use ($item, $data, $actor): SalesProductionRequirement {
            $so = SalesOrder::query()
                ->whereKey($item->sales_order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedItem = SalesOrderItem::query()
                ->whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($so->status, [SalesOrder::STATUS_CONFIRMED, SalesOrder::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Sales order {$so->so_number} must be confirmed before recording production requirements.");
            }

            if (! in_array($lockedItem->status, [SalesOrderItem::STATUS_OPEN, SalesOrderItem::STATUS_PARTIALLY_DISPATCHED], true)) {
                throw new SalesException("Line {$lockedItem->line_no} is '{$lockedItem->status}' and cannot request production.");
            }

            $lockedItem->unsetRelation('allocations');
            $lockedItem->unsetRelation('productionRequirements');

            $companyId = (int) $so->company_id;
            $available = $this->stockPosting->available($companyId, (int) $lockedItem->product_id, $lockedItem->product_variant_id);
            $allocated = $lockedItem->activeAllocatedStockQuantity();
            $remainingRequired = $lockedItem->unallocatedRemainingToDispatch();
            $alreadyPending = $lockedItem->pendingProductionQuantity();

            $maxRequestable = max(0.0, round($remainingRequired - $alreadyPending, self::PRECISION));
            $suggestedShortfall = max(0.0, round($maxRequestable - $available, self::PRECISION));

            $requestedQty = array_key_exists('shortfall_quantity', $data) && $data['shortfall_quantity'] !== null && $data['shortfall_quantity'] !== ''
                ? round((float) $data['shortfall_quantity'], self::PRECISION)
                : $suggestedShortfall;

            if ($requestedQty <= 0) {
                throw new SalesException('Shortfall quantity must be greater than zero.');
            }

            if ($requestedQty > $maxRequestable) {
                throw new SalesException(sprintf(
                    'Cannot request production for %s on line %d: maximum requestable unallocated shortfall is %s.',
                    $this->fmt($requestedQty),
                    $lockedItem->line_no,
                    $this->fmt($maxRequestable),
                ));
            }

            return SalesProductionRequirement::create([
                'company_id' => $companyId,
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $lockedItem->id,
                'product_id' => $lockedItem->product_id,
                'product_variant_id' => $lockedItem->product_variant_id,
                'stock_unit_id' => $lockedItem->stock_unit_id,
                'required_stock_quantity' => $remainingRequired,
                'available_stock_snapshot' => $available,
                'allocated_stock_snapshot' => $allocated,
                'shortfall_quantity' => $requestedQty,
                'fulfilled_quantity' => 0,
                'status' => SalesProductionRequirement::STATUS_PENDING,
                'production_order_id' => null,
                'requested_by' => $actor->id,
                'requested_at' => now(),
                'notes' => $this->nullableTrimmed($data['notes'] ?? null),
            ]);
        });
    }

    /**
     * Cancel a pending production requirement not yet linked to a Phase 9 Production Order.
     *
     * @throws SalesException
     */
    public function cancelProductionRequirement(SalesProductionRequirement $requirement, User $actor): SalesProductionRequirement
    {
        return DB::transaction(function () use ($requirement): SalesProductionRequirement {
            $locked = SalesProductionRequirement::query()
                ->whereKey($requirement->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SalesProductionRequirement::STATUS_PENDING || $locked->production_order_id !== null) {
                throw new SalesException('Only pending production requirements not yet linked to a production order can be cancelled.');
            }

            $locked->forceFill([
                'status' => SalesProductionRequirement::STATUS_CANCELLED,
            ])->save();

            return $locked->fresh();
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
