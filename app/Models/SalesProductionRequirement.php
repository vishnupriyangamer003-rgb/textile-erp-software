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

/**
 * Structured production shortfall requirement (PLAN Phase 8 -> Phase 9 boundary).
 *
 * Captures unfulfilled sales demand snapshots so Phase 9 Manufacturing can
 * link `production_orders` via `production_order_id` without schema rework.
 */
class SalesProductionRequirement extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_LINKED_TO_PRODUCTION = 'linked_to_production';

    public const STATUS_FULFILLED = 'fulfilled';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_LINKED_TO_PRODUCTION,
        self::STATUS_FULFILLED,
        self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'company_id',
        'sales_order_id',
        'sales_order_item_id',
        'product_id',
        'product_variant_id',
        'stock_unit_id',
        'required_stock_quantity',
        'available_stock_snapshot',
        'allocated_stock_snapshot',
        'shortfall_quantity',
        'fulfilled_quantity',
        'status',
        'production_order_id',
        'requested_by',
        'requested_at',
        'notes',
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
            'required_stock_quantity' => 'float',
            'available_stock_snapshot' => 'float',
            'allocated_stock_snapshot' => 'float',
            'shortfall_quantity' => 'float',
            'fulfilled_quantity' => 'float',
            'production_order_id' => 'integer',
            'requested_by' => 'integer',
            'requested_at' => 'datetime',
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

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Remaining shortfall quantity in `stock_unit_id` not yet fulfilled by production. */
    public function remainingShortfall(): float
    {
        return max(
            0.0,
            round((float) $this->shortfall_quantity - (float) $this->fulfilled_quantity, 6),
        );
    }
}
