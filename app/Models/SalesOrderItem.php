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

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Sales order line item (PLAN Phase 8, doc §10.1).
 *
 * `ordered_quantity` is recorded in `unit_id`; `stock_quantity` and
 * `dispatched_stock_quantity` are maintained in the product's authoritative
 * `stock_unit_id`. Helper calculations round to 6 decimal places and clamp
 * `>= 0.0` so capacity guards never drift on binary float arithmetic.
 */
class SalesOrderItem extends Model
{
    use CompanyScoped;

    public const STATUS_OPEN = 'open';

    public const STATUS_PARTIALLY_DISPATCHED = 'partially_dispatched';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_PARTIALLY_DISPATCHED,
        self::STATUS_DISPATCHED,
        self::STATUS_CLOSED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'company_id',
        'sales_order_id',
        'line_no',
        'product_id',
        'product_variant_id',
        'unit_id',
        'stock_unit_id',
        'ordered_quantity',
        'stock_quantity',
        'dispatched_stock_quantity',
        'requested_delivery_date',
        'instructions',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'sales_order_id' => 'integer',
            'line_no' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'unit_id' => 'integer',
            'stock_unit_id' => 'integer',
            'ordered_quantity' => 'float',
            'stock_quantity' => 'float',
            'dispatched_stock_quantity' => 'float',
            'requested_delivery_date' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SalesAllocation::class);
    }

    public function productionRequirements(): HasMany
    {
        return $this->hasMany(SalesProductionRequirement::class);
    }

    public function dispatchItems(): HasMany
    {
        return $this->hasMany(DispatchItem::class);
    }

    /** Active reserved stock quantity still promised to this line in `stock_unit_id`. */
    public function activeAllocatedStockQuantity(): float
    {
        $allocations = $this->relationLoaded('allocations')
            ? $this->allocations
            : $this->allocations()
                ->whereIn('status', [
                    SalesAllocation::STATUS_ACTIVE,
                    SalesAllocation::STATUS_PARTIALLY_DISPATCHED,
                ])
                ->get();

        $sum = $allocations
            ->whereIn('status', [
                SalesAllocation::STATUS_ACTIVE,
                SalesAllocation::STATUS_PARTIALLY_DISPATCHED,
            ])
            ->sum(fn (SalesAllocation $allocation): float => $allocation->remainingQuantity());

        return max(0.0, round((float) $sum, 6));
    }

    /** Remaining total quantity in `stock_unit_id` left to dispatch on this line. */
    public function remainingToDispatch(): float
    {
        return max(
            0.0,
            round((float) $this->stock_quantity - (float) $this->dispatched_stock_quantity, 6),
        );
    }

    /** Remaining open quantity not covered by active sales allocations. */
    public function unallocatedRemainingToDispatch(): float
    {
        return max(
            0.0,
            round($this->remainingToDispatch() - $this->activeAllocatedStockQuantity(), 6),
        );
    }

    /** Alias for remaining open unallocated capacity available for new allocations. */
    public function remainingToAllocate(): float
    {
        return $this->unallocatedRemainingToDispatch();
    }

    /** Pending production shortfall quantity awaiting or linked to Phase 9 production. */
    public function pendingProductionQuantity(): float
    {
        $requirements = $this->relationLoaded('productionRequirements')
            ? $this->productionRequirements
            : $this->productionRequirements()
                ->whereIn('status', [
                    SalesProductionRequirement::STATUS_PENDING,
                    SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
                ])
                ->get();

        $sum = $requirements
            ->whereIn('status', [
                SalesProductionRequirement::STATUS_PENDING,
                SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
            ])
            ->sum(fn (SalesProductionRequirement $requirement): float => $requirement->remainingShortfall());

        return max(0.0, round((float) $sum, 6));
    }
}
