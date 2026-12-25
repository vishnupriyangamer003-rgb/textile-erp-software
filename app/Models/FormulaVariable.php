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

class FormulaVariable extends Model
{
    use CompanyScoped;

    public const TYPE_DECIMAL = 'decimal';

    public const TYPE_INTEGER = 'integer';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_TEXT = 'text';

    public const TYPES = [
        self::TYPE_DECIMAL,
        self::TYPE_INTEGER,
        self::TYPE_BOOLEAN,
        self::TYPE_TEXT,
    ];

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_ORDER_QUANTITY = 'order_quantity';

    public const SOURCE_PRODUCT_ATTRIBUTE = 'product_attribute';

    public const SOURCE_BOM_VALUE = 'bom_value';

    public const SOURCE_PROCESS_STAGE = 'process_stage';

    public const SOURCE_MACHINE_CONFIG = 'machine_config';

    public const SOURCES = [
        self::SOURCE_MANUAL,
        self::SOURCE_ORDER_QUANTITY,
        self::SOURCE_PRODUCT_ATTRIBUTE,
        self::SOURCE_BOM_VALUE,
        self::SOURCE_PROCESS_STAGE,
        self::SOURCE_MACHINE_CONFIG,
    ];

    protected $fillable = [
        'company_id',
        'formula_version_id',
        'code',
        'label',
        'data_type',
        'unit_id',
        'source_type',
        'source_attribute_id',
        'default_value',
        'min_value',
        'max_value',
        'is_required',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'formula_version_id' => 'integer',
            'unit_id' => 'integer',
            'source_attribute_id' => 'integer',
            'min_value' => 'float',
            'max_value' => 'float',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(FormulaVersion::class, 'formula_version_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function sourceAttribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'source_attribute_id');
    }
}
