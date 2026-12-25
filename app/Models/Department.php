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

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'branch_id',
        'name',
        'code',
        'is_active',
        'permitted_production_methods',
        'default_production_method',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'branch_id' => 'integer',
            'is_active' => 'boolean',
            'permitted_production_methods' => 'array',
        ];
    }

    /**
     * Manufacturing methods this department allows (PLAN Phase 9, doc 11.1:
     * departments may configure permitted methods; null = no restriction,
     * both company-level methods apply).
     *
     * @return array<int, string>
     */
    public function permittedProductionMethods(): array
    {
        $methods = $this->permitted_production_methods;

        if (! is_array($methods) || $methods === []) {
            return ProductionOrder::METHODS;
        }

        $permitted = array_values(array_intersect($methods, ProductionOrder::METHODS));

        return $permitted === [] ? ProductionOrder::METHODS : $permitted;
    }

    /** Department default method, or null when none is configured. */
    public function defaultProductionMethod(): ?string
    {
        $method = $this->default_production_method;

        return $method !== null && in_array($method, $this->permittedProductionMethods(), true)
            ? $method
            : null;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        return $companyId === null ? $query->whereRaw('1 = 0') : $query->where('company_id', $companyId);
    }

    /**
     * Delete guard (PLAN Phase 10): sections, plus any WIP the department is
     * booked against. `production_stage_entries`, `production_stage_balances`,
     * `production_stage_transfers` and `production_stage_rejections` all hold
     * `department_id` as RESTRICT — the department is one of the three
     * distinct WIP dimensions (doc 12.2) and must never be deleted out from
     * under its balances.
     */
    public function hasChildren(): bool
    {
        if ($this->sections()->exists()) {
            return true;
        }

        if (ProductionStageBalance::query()->where('department_id', $this->id)->exists()) {
            return true;
        }

        if (ProductionStageEntry::query()->where('department_id', $this->id)->exists()) {
            return true;
        }

        if (ProductionStageRejection::query()->where('department_id', $this->id)->exists()) {
            return true;
        }

        return ProductionStageTransfer::query()
            ->where('source_department_id', $this->id)
            ->orWhere('destination_department_id', $this->id)
            ->exists();
    }
}
