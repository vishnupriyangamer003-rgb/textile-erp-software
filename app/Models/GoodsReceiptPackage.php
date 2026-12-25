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
 * Physical package captured under a GRN line / allocation (PLAN Phase 5, doc §7.3).
 */
class GoodsReceiptPackage extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'goods_receipt_item_id',
        'goods_receipt_allocation_id',
        'inventory_package_id',
        'stock_movement_id',
        'package_code',
        'package_type_id',
        'quantity_type',
        'standard_quantity',
        'quantity',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'goods_receipt_item_id' => 'integer',
            'goods_receipt_allocation_id' => 'integer',
            'inventory_package_id' => 'integer',
            'stock_movement_id' => 'integer',
            'package_type_id' => 'integer',
            'standard_quantity' => 'float',
            'quantity' => 'float',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function goodsReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItem::class);
    }

    public function allocation(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptAllocation::class, 'goods_receipt_allocation_id');
    }

    public function inventoryPackage(): BelongsTo
    {
        return $this->belongsTo(InventoryPackage::class);
    }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    public function packageType(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'package_type_id');
    }
}
