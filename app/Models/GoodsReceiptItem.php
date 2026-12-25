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
 * Goods receipt line item (PLAN Phase 5, doc §7.3–§7.5).
 *
 * Enforces disjoint quantity partition:
 * `accepted_quantity + rejected_quantity + held_quantity === received_quantity`.
 * Only `accepted_stock_quantity` (via child allocations) is posted to the
 * stock ledger; `held_quantity` stays tracked here isolated from on-hand stock.
 */
class GoodsReceiptItem extends Model
{
    use CompanyScoped;

    public const QUALITY_ACCEPTED = 'accepted';

    public const QUALITY_HOLD = 'hold';

    public const QUALITY_REJECTED = 'rejected';

    public const QUALITY_PARTIAL = 'partial';

    public const QUALITY_STATUSES = [
        self::QUALITY_ACCEPTED,
        self::QUALITY_HOLD,
        self::QUALITY_REJECTED,
        self::QUALITY_PARTIAL,
    ];

    protected $fillable = [
        'company_id',
        'goods_receipt_id',
        'purchase_order_item_id',
        'line_no',
        'item_classification',
        'product_id',
        'product_variant_id',
        'unit_id',
        'stock_unit_id',
        'received_quantity',
        'accepted_quantity',
        'rejected_quantity',
        'held_quantity',
        'accepted_stock_quantity',
        'quality_status',
        'hold_reason',
        'rejection_reason',
        'suggested_godown_id',
        'suggested_location_id',
        'suggestion_rule',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'goods_receipt_id' => 'integer',
            'purchase_order_item_id' => 'integer',
            'line_no' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'unit_id' => 'integer',
            'stock_unit_id' => 'integer',
            'received_quantity' => 'float',
            'accepted_quantity' => 'float',
            'rejected_quantity' => 'float',
            'held_quantity' => 'float',
            'accepted_stock_quantity' => 'float',
            'suggested_godown_id' => 'integer',
            'suggested_location_id' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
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

    public function suggestedGodown(): BelongsTo
    {
        return $this->belongsTo(Godown::class, 'suggested_godown_id');
    }

    public function suggestedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'suggested_location_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(GoodsReceiptAllocation::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(GoodsReceiptPackage::class);
    }
}
