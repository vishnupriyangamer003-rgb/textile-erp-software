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

class BomItemSubstitution extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'bom_item_id',
        'substitute_product_id',
        'substitute_variant_id',
        'priority',
        'conversion_factor',
        'unit_id',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'bom_item_id' => 'integer',
            'substitute_product_id' => 'integer',
            'substitute_variant_id' => 'integer',
            'priority' => 'integer',
            'conversion_factor' => 'float',
            'unit_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function bomItem(): BelongsTo
    {
        return $this->belongsTo(BomItem::class);
    }

    public function substituteProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'substitute_product_id');
    }

    public function substituteVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'substitute_variant_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
