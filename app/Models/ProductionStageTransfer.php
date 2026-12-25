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
 * One stage-to-stage movement event (PLAN Phase 10, doc 12.3/12.4).
 *
 * The human-readable header of a move; the two signed legs that actually
 * change the balances live in `production_stage_entries` and point back
 * here with `transfer_id`, so BOTH sides of the transfer always reconcile
 * to one event (doc 12.4 "reconcile both sides and preserve the full
 * movement history").
 *
 * Stage and department are kept as FOUR columns (source/destination each)
 * because a move may change the stage, the department, or both — doc 12.2
 * requires them to stay distinct dimensions.
 */
class ProductionStageTransfer extends Model
{
    use CompanyScoped;

    public const UPDATED_AT = null;

    protected $fillable = [
        'company_id',
        'production_order_id',
        'source_stage_id',
        'destination_stage_id',
        'source_department_id',
        'destination_department_id',
        'quantity',
        'unit_id',
        'is_partial',
        'reason',
        'initiated_by',
        'transferred_at',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'source_stage_id' => 'integer',
            'destination_stage_id' => 'integer',
            'source_department_id' => 'integer',
            'destination_department_id' => 'integer',
            'quantity' => 'float',
            'unit_id' => 'integer',
            'is_partial' => 'boolean',
            'initiated_by' => 'integer',
            'transferred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function sourceStage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'source_stage_id');
    }

    public function destinationStage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'destination_stage_id');
    }

    public function sourceDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'source_department_id');
    }

    public function destinationDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'destination_department_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /** Both signed legs (source −quantity, destination +quantity). */
    public function entries(): HasMany
    {
        return $this->hasMany(ProductionStageEntry::class, 'transfer_id');
    }
}
