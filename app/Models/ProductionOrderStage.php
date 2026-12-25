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
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Stage progress row snapshotted onto one production order (PLAN Phase 9,
 * doc 11.2 step 5, PLAN "completion requires all stages"). The production
 * order may only complete when every row is `completed`.
 *
 * Phase 10 (PLAN decision D6) copies the route's department, work
 * instructions, dependency, unit labels, quality checkpoint and the
 * partial/rework permissions onto this row at creation, so editing the
 * route later never rewrites an order already on the floor.
 */
class ProductionOrderStage extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    protected $fillable = [
        'company_id',
        'production_order_id',
        'production_stage_id',
        'production_route_stage_id',
        'department_id',
        'depends_on_production_order_stage_id',
        'name',
        'sort_order',
        'status',
        'work_instructions',
        'quality_checkpoint',
        'allows_partial',
        'allows_rework',
        'source_unit_label',
        'target_unit_label',
        'started_at',
        'completed_at',
        'notes',
        'completed_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'production_stage_id' => 'integer',
            'production_route_stage_id' => 'integer',
            'department_id' => 'integer',
            'depends_on_production_order_stage_id' => 'integer',
            'sort_order' => 'integer',
            'allows_partial' => 'boolean',
            'allows_rework' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'completed_by' => 'integer',
        ];
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'production_stage_id');
    }

    /** The route row this stage row was copied from (PLAN Phase 10, D6). */
    public function routeStage(): BelongsTo
    {
        return $this->belongsTo(ProductionRouteStage::class, 'production_route_stage_id');
    }

    /** Responsible team for this stage of this order (doc 12.2). */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** The earlier order stage this one waits for (doc 12.1 dependencies). */
    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(self::class, 'depends_on_production_order_stage_id');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** Live work assignment for this stage (one row max — unique). */
    public function assignment(): HasOne
    {
        return $this->hasOne(ProductionStageAssignment::class, 'production_order_stage_id');
    }

    /** WIP ledger rows booked against this stage of this order. */
    public function wipEntries(): HasMany
    {
        return $this->hasMany(ProductionStageEntry::class, 'production_order_stage_id');
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }
}
