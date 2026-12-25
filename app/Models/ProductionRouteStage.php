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
 * One stage row inside a production route (PLAN Phase 10, doc 12.1).
 *
 * `sort_order` is the sequence; `depends_on_route_stage_id` may only point
 * at an EARLIER row, which makes the dependency graph acyclic by
 * construction (validated in the FormRequest).
 *
 * `input_unit_id`/`output_unit_id` are informational labels on the work
 * instruction (PLAN decision D2 — WIP is always in the order's
 * `stock_unit_id`), and `allows_partial`/`allows_rework` are the doc 12.1
 * "permitted rework or partial completion behaviour" switches copied onto
 * each order's stage snapshot.
 */
class ProductionRouteStage extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'production_route_id',
        'production_stage_id',
        'sort_order',
        'department_id',
        'depends_on_route_stage_id',
        'work_instructions',
        'input_unit_id',
        'output_unit_id',
        'quality_checkpoint',
        'allows_partial',
        'allows_rework',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_route_id' => 'integer',
            'production_stage_id' => 'integer',
            'sort_order' => 'integer',
            'department_id' => 'integer',
            'depends_on_route_stage_id' => 'integer',
            'input_unit_id' => 'integer',
            'output_unit_id' => 'integer',
            'allows_partial' => 'boolean',
            'allows_rework' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(ProductionRoute::class, 'production_route_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'production_stage_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_route_stage_id');
    }

    public function inputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'input_unit_id');
    }

    public function outputUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'output_unit_id');
    }

    /** Order-stage rows that copied this route row (D6 snapshot). */
    public function orderStages(): HasMany
    {
        return $this->hasMany(ProductionOrderStage::class, 'production_route_stage_id');
    }
}
