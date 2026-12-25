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
 * Derived WIP balance per (order, stage, department) — four separate
 * buckets so rework and scrap never mix into good WIP (PLAN Phase 10,
 * doc 12.4, invariant I1).
 *
 * PURE DERIVED DATA: it must always equal the sum of its signed
 * `production_stage_entries` rows, so it is written ONLY inside the
 * transaction that writes the ledger — never on its own, never by hand.
 * Like `stock_balances` it is deliberately NOT in `config/audit.php`.
 *
 * ⚠️ `department_id` is nullable and MySQL/MariaDB treat NULLs as distinct
 * in a unique index: the service must SELECT-then-INSERT inside the lock.
 */
class ProductionStageBalance extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'production_order_id',
        'production_stage_id',
        'department_id',
        'good_quantity',
        'rework_quantity',
        'rejected_quantity',
        'scrap_quantity',
        'unit_id',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'production_order_id' => 'integer',
            'production_stage_id' => 'integer',
            'department_id' => 'integer',
            'good_quantity' => 'float',
            'rework_quantity' => 'float',
            'rejected_quantity' => 'float',
            'scrap_quantity' => 'float',
            'unit_id' => 'integer',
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

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /** Total of all four buckets — useful for "is anything left here?" checks. */
    public function totalQuantity(): float
    {
        return round(
            $this->good_quantity + $this->rework_quantity
            + $this->rejected_quantity + $this->scrap_quantity,
            6,
        );
    }

    public function isEmpty(): bool
    {
        return $this->totalQuantity() === 0.0;
    }
}
