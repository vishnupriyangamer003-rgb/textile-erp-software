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
 * Output receipt with the four dispositions apart (PLAN Phase 9, doc 11.5).
 * Only `good_quantity` posts an `inward` finished-goods movement.
 */
class ProductionOutput extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'production_order_id',
        'product_id',
        'product_variant_id',
        'stock_unit_id',
        'good_quantity',
        'rejected_quantity',
        'rework_quantity',
        'scrap_quantity',
        'godown_id',
        'location_id',
        'department_id',
        'stock_movement_id',
        'recorded_by',
        'recorded_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'stock_unit_id' => 'integer',
            'good_quantity' => 'float',
            'rejected_quantity' => 'float',
            'rework_quantity' => 'float',
            'scrap_quantity' => 'float',
            'godown_id' => 'integer',
            'location_id' => 'integer',
            'department_id' => 'integer',
            'stock_movement_id' => 'integer',
            'recorded_by' => 'integer',
            'recorded_at' => 'datetime',
        ];
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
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

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ProductionOutputAllocation::class, 'production_output_id');
    }

    /** Total quantity of all four dispositions on this receipt. */
    public function totalQuantity(): float
    {
        return round(
            (float) $this->good_quantity
            + (float) $this->rejected_quantity
            + (float) $this->rework_quantity
            + (float) $this->scrap_quantity,
            6,
        );
    }
}
