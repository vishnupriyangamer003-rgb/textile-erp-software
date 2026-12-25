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
 * Claim of good output for one sales order line (PLAN Phase 9, doc 11.1,
 * doc 11.3 excess rule: 1000 ordered / 1200 good -> 1000 allocated here,
 * 200 left as balance stock). Not a stock movement - the good output is
 * already in the godown.
 */
class ProductionOutputAllocation extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'production_order_id',
        'production_output_id',
        'sales_order_id',
        'sales_order_item_id',
        'product_id',
        'product_variant_id',
        'stock_unit_id',
        'allocated_quantity',
        'allocated_by',
        'allocated_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'production_output_id' => 'integer',
            'sales_order_id' => 'integer',
            'sales_order_item_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'stock_unit_id' => 'integer',
            'allocated_quantity' => 'float',
            'allocated_by' => 'integer',
            'allocated_at' => 'datetime',
        ];
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function productionOutput(): BelongsTo
    {
        return $this->belongsTo(ProductionOutput::class);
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

    public function allocator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'allocated_by');
    }
}
