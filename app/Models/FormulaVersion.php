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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class FormulaVersion extends Model
{
    use CompanyScoped;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_RETIRED = 'retired';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_APPROVED,
        self::STATUS_RETIRED,
    ];

    public const ROUNDING_HALF_UP = 'half_up';

    public const ROUNDING_HALF_DOWN = 'half_down';

    public const ROUNDING_HALF_EVEN = 'half_even';

    public const ROUNDING_CEIL = 'ceil';

    public const ROUNDING_FLOOR = 'floor';

    public const ROUNDING_MODES = [
        self::ROUNDING_HALF_UP,
        self::ROUNDING_HALF_DOWN,
        self::ROUNDING_HALF_EVEN,
        self::ROUNDING_CEIL,
        self::ROUNDING_FLOOR,
    ];

    protected $fillable = [
        'company_id',
        'formula_id',
        'version_no',
        'status',
        'expression',
        'output_unit_id',
        'wastage_pct',
        'min_result',
        'max_result',
        'precision',
        'rounding_mode',
        'effective_from',
        'effective_to',
        'change_notes',
        'created_by',
        'approved_by',
        'approved_at',
        'retired_by',
        'retired_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'formula_id' => 'integer',
            'version_no' => 'integer',
            'output_unit_id' => 'integer',
            'wastage_pct' => 'float',
            'min_result' => 'float',
            'max_result' => 'float',
            'precision' => 'integer',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'created_by' => 'integer',
            'approved_by' => 'integer',
            'approved_at' => 'datetime',
            'retired_by' => 'integer',
            'retired_at' => 'datetime',
        ];
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function formula(): BelongsTo
    {
        return $this->belongsTo(Formula::class);
    }

    public function outputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'output_unit_id');
    }

    public function variables(): HasMany
    {
        return $this->hasMany(FormulaVariable::class)->orderBy('sort_order');
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(FormulaCondition::class)->orderBy('priority');
    }

    public function tests(): HasMany
    {
        return $this->hasMany(FormulaTest::class);
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(FormulaCalculationSnapshot::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->latest();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function retirer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retired_by');
    }
}
