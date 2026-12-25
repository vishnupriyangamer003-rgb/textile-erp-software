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
 * Sales dispatch line item (PLAN Phase 8, doc §10.1).
 *
 * Links an outward stock line to its target SalesOrderItem, optional
 * SalesAllocation (released before outward issue on post), optional physical
 * InventoryPackage, and posted StockMovement ledger entry.
 */
class DispatchItem extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'dispatch_id',
        'sales_order_item_id',
        'sales_allocation_id',
        'line_no',
        'product_id',
        'product_variant_id',
        'unit_id',
        'stock_unit_id',
        'dispatched_quantity',
        'stock_quantity',
        'godown_id',
        'location_id',
        'inventory_package_id',
        'stock_movement_id',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'dispatch_id' => 'integer',
            'sales_order_item_id' => 'integer',
            'sales_allocation_id' => 'integer',
            'line_no' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'unit_id' => 'integer',
            'stock_unit_id' => 'integer',
            'dispatched_quantity' => 'float',
            'stock_quantity' => 'float',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'inventory_package_id' => 'integer',
            'stock_movement_id' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function salesAllocation(): BelongsTo
    {
        return $this->belongsTo(SalesAllocation::class);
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

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function inventoryPackage(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class, 'inventory_package_id');
    }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
