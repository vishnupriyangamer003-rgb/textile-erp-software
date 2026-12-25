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
 * Sales stock allocation against a confirmed order line (PLAN Phase 8, doc §10.1).
 *
 * Tracks stock reserved at a specific `(godown_id, location_id)` address via
 * `StockPostingService::reserve()`, along with consumed dispatch and explicit
 * release quantities.
 */
class SalesAllocation extends Model
{
    use CompanyScoped;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PARTIALLY_DISPATCHED = 'partially_dispatched';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_RELEASED = 'released';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PARTIALLY_DISPATCHED,
        self::STATUS_DISPATCHED,
        self::STATUS_RELEASED,
    ];

    protected $fillable = [
        'company_id',
        'sales_order_id',
        'sales_order_item_id',
        'product_id',
        'product_variant_id',
        'stock_unit_id',
        'godown_id',
        'location_id',
        'allocated_stock_quantity',
        'dispatched_stock_quantity',
        'released_stock_quantity',
        'status',
        'reserve_movement_id',
        'allocated_by',
        'allocated_at',
        'released_by',
        'released_at',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'sales_order_id' => 'integer',
            'sales_order_item_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'stock_unit_id' => 'integer',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'allocated_stock_quantity' => 'float',
            'dispatched_stock_quantity' => 'float',
            'released_stock_quantity' => 'float',
            'reserve_movement_id' => 'integer',
            'allocated_by' => 'integer',
            'allocated_at' => 'datetime',
            'released_by' => 'integer',
            'released_at' => 'datetime',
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

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function reserveMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'reserve_movement_id');
    }

    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function dispatchItems(): HasMany
    {
        return $this->hasMany(DispatchItem::class);
    }

    /** Remaining unconsumed, unreleased reservation quantity in `stock_unit_id`. */
    public function remainingQuantity(): float
    {
        return max(
            0.0,
            round(
                (float) $this->allocated_stock_quantity
                - (float) $this->dispatched_stock_quantity
                - (float) $this->released_stock_quantity,
                6,
            ),
        );
    }
}
