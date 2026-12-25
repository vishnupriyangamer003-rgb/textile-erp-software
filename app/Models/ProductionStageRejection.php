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
 * A rejected / reworked / scrapped lot at a stage (PLAN Phase 10,
 * doc 14 `production_stage_rejections`, doc 12.4 "record rejection, rework,
 * scrap and wastage independently from good WIP").
 *
 * Always paired with the ledger entry that moved the quantity out of the
 * good bucket (`entry_id`), so the workbench and the four WIP buckets can
 * never disagree. `disposition` says what happens next: `reject` stays out
 * of production, `rework` may be sent back onto the floor, `scrap` leaves
 * for good.
 */
class ProductionStageRejection extends Model
{
    use CompanyScoped;

    public const DISPOSITION_REJECT = 'reject';

    public const DISPOSITION_REWORK = 'rework';

    public const DISPOSITION_SCRAP = 'scrap';

    public const DISPOSITIONS = [
        self::DISPOSITION_REJECT,
        self::DISPOSITION_REWORK,
        self::DISPOSITION_SCRAP,
    ];

    protected $fillable = [
        'company_id',
        'production_order_id',
        'production_stage_id',
        'department_id',
        'entry_id',
        'disposition',
        'quantity',
        'unit_id',
        'reason',
        'inspection_id',
        'detected_by',
        'decided_by',
        'decided_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'production_stage_id' => 'integer',
            'department_id' => 'integer',
            'entry_id' => 'integer',
            'quantity' => 'float',
            'unit_id' => 'integer',
            'inspection_id' => 'integer',
            'detected_by' => 'integer',
            'decided_by' => 'integer',
            'decided_at' => 'datetime',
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

    public function stage(): BelongsTo
    {
        return $this->belongsTo(ProductionStage::class, 'production_stage_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(ProductionStageEntry::class, 'entry_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function detector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'detected_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
