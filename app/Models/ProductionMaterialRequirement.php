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
 * Planned material line for a production order (PLAN Phase 9, doc 11.2
 * step 3). The plan side of the PLAN identity - actuals are SUMmed from the
 * issue/return/consumption children so no cached counter can drift:
 *
 *     issued - returned - wastage == consumed   (unaccountedQuantity() == 0)
 */
class ProductionMaterialRequirement extends Model
{
    use CompanyScoped;

    public const SOURCE_BOM = 'bom';

    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'company_id',
        'production_order_id',
        'product_id',
        'product_variant_id',
        'unit_id',
        'required_quantity',
        'stock_unit_id',
        'required_stock_quantity',
        'bom_item_id',
        'stage_hint',
        'is_optional',
        'source',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'product_id' => 'integer',
            'product_variant_id' => 'integer',
            'unit_id' => 'integer',
            'required_quantity' => 'float',
            'stock_unit_id' => 'integer',
            'required_stock_quantity' => 'float',
            'bom_item_id' => 'integer',
            'is_optional' => 'boolean',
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

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(BomItem::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(ProductionMaterialIssue::class, 'material_requirement_id');
    }

    public function materialReturns(): HasMany
    {
        return $this->hasMany(ProductionMaterialReturn::class, 'material_requirement_id');
    }

    public function consumptionRecords(): HasMany
    {
        return $this->hasMany(ProductionConsumptionRecord::class, 'material_requirement_id');
    }

    /** Total issued to the floor (stock units). */
    public function issuedTotal(): float
    {
        return round((float) $this->issues()->sum('quantity'), 6);
    }

    /** Total returned to store (stock units). */
    public function returnedTotal(): float
    {
        return round((float) $this->materialReturns()->sum('quantity'), 6);
    }

    /** Total actually used (stock units). */
    public function consumedTotal(): float
    {
        return round((float) $this->consumptionRecords()->sum('consumed_quantity'), 6);
    }

    /** Total lost on the floor (stock units). */
    public function wastageTotal(): float
    {
        return round((float) $this->consumptionRecords()->sum('wastage_quantity'), 6);
    }

    /**
     * Issued material not yet accounted for:
     * `issued - returned - wastage - consumed`. Completion requires 0.
     */
    public function unaccountedQuantity(): float
    {
        return round(
            $this->issuedTotal() - $this->returnedTotal() - $this->wastageTotal() - $this->consumedTotal(),
            6,
        );
    }

    /** The PLAN identity holds for this requirement right now. */
    public function identityHolds(): bool
    {
        return abs($this->unaccountedQuantity()) < 0.0000005;
    }
}
