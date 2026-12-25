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
 * Live work assignment for one order stage (PLAN Phase 10, doc 14
 * `production_stage_assignments`).
 *
 * One row per order stage (unique `production_order_stage_id`): the stage
 * is handed to a responsible department / operator and moves through
 * pending → in_progress → blocked → completed. Operational state, so the
 * department and user FKs are `nullOnDelete` (reassigning is normal);
 * the order FKs are RESTRICT.
 */
class ProductionStageAssignment extends Model
{
    use CompanyScoped;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_IN_PROGRESS,
        self::STATUS_BLOCKED,
        self::STATUS_COMPLETED,
    ];

    protected $fillable = [
        'company_id',
        'production_order_id',
        'production_order_stage_id',
        'department_id',
        'assigned_to',
        'status',
        'assigned_by',
        'notes',
        'assigned_at',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'production_order_stage_id' => 'integer',
            'department_id' => 'integer',
            'assigned_to' => 'integer',
            'assigned_by' => 'integer',
            'assigned_at' => 'datetime',
        ];
    }

    public function productionOrder(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'production_order_id');
    }

    public function orderStage(): BelongsTo
    {
        return $this->belongsTo(ProductionOrderStage::class, 'production_order_stage_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }
}
