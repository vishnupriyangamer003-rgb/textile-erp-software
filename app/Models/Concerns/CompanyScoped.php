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

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Shared scopes for master tables that carry a company scope column.
 * Every master is queried with `forCompany()` so one tenant can never see
 * another tenant's rows (PLAN §5 scoping rules).
 */
trait CompanyScoped
{
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Limit to one company; a null scope matches nothing (never "everything"). */
    public function scopeForCompany(Builder $query, ?int $companyId): Builder
    {
        return $companyId === null ? $query->whereRaw('1 = 0') : $query->where('company_id', $companyId);
    }
}
