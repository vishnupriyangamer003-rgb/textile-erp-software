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

class BomItem extends Model
{
    use CompanyScoped;

    public const MODE_FIXED = 'fixed';

    public const MODE_FORMULA = 'formula';

    public const MODES = [
        self::MODE_FIXED,
        self::MODE_FORMULA,
    ];

    protected $fillable = [
        'company_id',
        'bom_version_id',
        'sort_order',
        'component_product_id',
        'component_variant_id',
        'quantity_mode',
        'fixed_quantity',
        'formula_id',
        'formula_version_id',
        'unit_id',
        'wastage_pct',
        'stage_hint',
        'is_optional',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'bom_version_id' => 'integer',
            'sort_order' => 'integer',
            'component_product_id' => 'integer',
            'component_variant_id' => 'integer',
            'fixed_quantity' => 'float',
            'formula_id' => 'integer',
            'formula_version_id' => 'integer',
            'unit_id' => 'integer',
            'wastage_pct' => 'float',
            'is_optional' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(BomVersion::class, 'bom_version_id');
    }

    public function componentProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'component_product_id');
    }

    public function componentVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'component_variant_id');
    }

    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    public function formulaVersion(): BelongsTo
    {
        return $this->belongsTo(FormulaVersion::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function formulaMappings(): HasMany
    {
        return $this->hasMany(BomItemFormulaMapping::class);
    }

    public function substitutions(): HasMany
    {
        return $this->hasMany(BomItemSubstitution::class)->orderBy('priority');
    }
}
