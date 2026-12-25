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
 * Split destination allocation for an accepted GRN line (PLAN Phase 5, doc §7.4).
 *
 * Records where accepted stock was placed, whether the suggested destination
 * was overridden (plus reason and actor), and the resulting `StockMovement`.
 */
class GoodsReceiptAllocation extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'goods_receipt_item_id',
        'godown_id',
        'location_id',
        'department_id',
        'quantity',
        'stock_quantity',
        'suggested_godown_id',
        'suggested_location_id',
        'is_override',
        'override_reason',
        'overridden_by',
        'overridden_at',
        'stock_movement_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'goods_receipt_item_id' => 'integer',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'department_id' => 'integer',
            'quantity' => 'float',
            'stock_quantity' => 'float',
            'suggested_godown_id' => 'integer',
            'suggested_location_id' => 'integer',
            'is_override' => 'boolean',
            'overridden_by' => 'integer',
            'overridden_at' => 'datetime',
            'stock_movement_id' => 'integer',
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

    public function godown(): BelongsTo
    {
        return $this->belongsTo(Godown::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function suggestedGodown(): BelongsTo
    {
        return $this->belongsTo(Godown::class, 'suggested_godown_id');
    }

    public function suggestedLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'suggested_location_id');
    }

    public function overriddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by');
    }

    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(GoodsReceiptPackage::class);
    }
}
