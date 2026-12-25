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

class BomItemFormulaMapping extends Model
{
    use CompanyScoped;

    public const SOURCE_PARENT_QTY = 'parent_qty';

    public const SOURCE_PRODUCT_ATTR = 'product_attribute';

    public const SOURCE_COMPONENT_ATTR = 'component_attribute';

    public const SOURCE_CONSTANT = 'constant';

    public const SOURCES = [
        self::SOURCE_PARENT_QTY,
        self::SOURCE_PRODUCT_ATTR,
        self::SOURCE_COMPONENT_ATTR,
        self::SOURCE_CONSTANT,
    ];

    protected $fillable = [
        'company_id',
        'bom_item_id',
        'variable_code',
        'source_type',
        'source_attribute_id',
        'constant_value',
        'unit_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'bom_item_id' => 'integer',
            'source_attribute_id' => 'integer',
            'unit_id' => 'integer',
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

    public function sourceAttribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'source_attribute_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
