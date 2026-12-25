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
 * Order-based production claim on one sales order line (PLAN Phase 9,
 * doc 11.1). `linked_quantity` is the claim; `allocated_quantity` the part
 * already received from good output.
 */
class ProductionOrderSalesOrderLink extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'production_order_id',
        'sales_order_id',
        'sales_order_item_id',
        'product_id',
        'product_variant_id',
        'linked_quantity',
        'allocated_quantity',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'sales_order_id' => 'integer',
            'sales_order_item_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'linked_quantity' => 'float',
            'allocated_quantity' => 'float',
        ];
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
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

    /** Claim still waiting for good output. */
    public function remainingQuantity(): float
    {
        return round(max(0.0, (float) $this->linked_quantity - (float) $this->allocated_quantity), 6);
    }
}
