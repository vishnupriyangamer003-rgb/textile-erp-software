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
 * One measurable criterion of a quality standard (PLAN Phase 6, M6).
 *
 * Numeric criteria carry an optional inclusive band (`min_value`/`max_value`)
 * plus the unit the reading is taken in. `data_type` reuses the Phase 2 typed
 * vocabulary so the result validator can mirror the same rules.
 */
class QualityCriterion extends Model
{
    use CompanyScoped;

    public const TYPE_DECIMAL = 'decimal';

    public const TYPE_INTEGER = 'integer';

    public const TYPE_BOOLEAN = 'boolean';

    public const TYPE_TEXT = 'text';

    public const TYPE_DATE = 'date';

    public const TYPE_MEASUREMENT = 'measurement';

    public const DATA_TYPES = [
        self::TYPE_DECIMAL,
        self::TYPE_INTEGER,
        self::TYPE_BOOLEAN,
        self::TYPE_TEXT,
        self::TYPE_DATE,
        self::TYPE_MEASUREMENT,
    ];

    protected $fillable = [
        'company_id',
        'quality_standard_id',
        'name',
        'data_type',
        'unit_id',
        'min_value',
        'max_value',
        'is_mandatory',
        'sort_order',
        'help_text',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'quality_standard_id' => 'integer',
            'unit_id' => 'integer',
            'min_value' => 'float',
            'max_value' => 'float',
            'is_mandatory' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function standard(): BelongsTo
    {
        return $this->belongsTo(QualityStandard::class, 'quality_standard_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** Numeric criteria are the only ones that can carry a band. */
    public function isNumeric(): bool
    {
        return in_array($this->data_type, [self::TYPE_DECIMAL, self::TYPE_INTEGER, self::TYPE_MEASUREMENT], true);
    }
}
