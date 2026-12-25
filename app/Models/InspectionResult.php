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
 * One measured reading produced by an inspection (PLAN Phase 6, M6).
 *
 * The criterion's band and unit are COPIED onto the row when the reading is
 * taken, so editing or retiring a standard never changes what a past
 * inspection recorded (PLAN §10 invariant 10 — historical snapshots kept).
 * `is_pass` is likewise stored, so the verdict cannot drift when the band is
 * later edited.
 */
class InspectionResult extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'inspection_id',
        'quality_criterion_id',
        'criterion_name',
        'data_type',
        'unit_id',
        'min_value',
        'max_value',
        'is_mandatory',
        'measured_value',
        'measured_text',
        'is_pass',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'inspection_id' => 'integer',
            'quality_criterion_id' => 'integer',
            'unit_id' => 'integer',
            'min_value' => 'float',
            'max_value' => 'float',
            'is_mandatory' => 'boolean',
            'measured_value' => 'float',
            'is_pass' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(QualityCriterion::class, 'quality_criterion_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
