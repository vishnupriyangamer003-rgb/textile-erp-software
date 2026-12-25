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
 * Configured production stage (PLAN Phase 9, doc 11.2 step 5; Phase 10
 * groups these into routes). Orders snapshot active stages at creation.
 */
class ProductionStage extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'sort_order',
        'department_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'sort_order' => 'integer',
            'department_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function orderStages(): HasMany
    {
        return $this->hasMany(ProductionOrderStage::class, 'production_stage_id');
    }

    /** Route rows that place this stage in a sequence (PLAN Phase 10). */
    public function routeStages(): HasMany
    {
        return $this->hasMany(ProductionRouteStage::class, 'production_stage_id');
    }

    /** WIP ledger rows booked against this stage. */
    public function wipEntries(): HasMany
    {
        return $this->hasMany(ProductionStageEntry::class, 'production_stage_id');
    }

    /** Derived WIP balances held at this stage. */
    public function wipBalances(): HasMany
    {
        return $this->hasMany(ProductionStageBalance::class, 'production_stage_id');
    }

    public function outgoingTransfers(): HasMany
    {
        return $this->hasMany(ProductionStageTransfer::class, 'source_stage_id');
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(ProductionStageTransfer::class, 'destination_stage_id');
    }

    public function stageRejections(): HasMany
    {
        return $this->hasMany(ProductionStageRejection::class, 'production_stage_id');
    }

    /**
     * Delete guard: a stage that a route still sequences, or that holds WIP
     * history, must be deactivated instead of deleted (PLAN Phase 10).
     *
     * Order snapshots are NOT counted — `production_order_stages` is
     * `nullOnDelete`, so orders that already copied this stage keep their
     * snapshot exactly as the flash message promises.
     */
    public function hasChildren(): bool
    {
        if ($this->routeStages()->exists() || $this->wipBalances()->exists()) {
            return true;
        }

        if ($this->wipEntries()->exists() || $this->stageRejections()->exists()) {
            return true;
        }

        return $this->outgoingTransfers()->exists() || $this->incomingTransfers()->exists();
    }
}
