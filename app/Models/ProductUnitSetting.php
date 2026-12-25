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
 * Unit roles for one product (doc §6.1): purchase / stock / sales /
 * production unit may all differ. The stock unit is the product's inventory
 * base and must not change once inventory transactions exist (Phase 4 guard).
 *
 * One row per product; every unit column is nullable so a product can be
 * created before its unit roles are configured.
 */
class ProductUnitSetting extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'product_id',
        'purchase_unit_id',
        'stock_unit_id',
        'sales_unit_id',
        'production_unit_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_id' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'stock_unit_id');
    }

    public function salesUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'sales_unit_id');
    }

    public function productionUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'production_unit_id');
    }
}
