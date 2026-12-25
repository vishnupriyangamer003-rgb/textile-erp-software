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
 * A person working at the mill (PLAN Phase 22).
 *
 * Company-scoped like every master: a tenant only ever sees its own staff.
 * `user_id` is an OPTIONAL link to a software login — floor workers without
 * an account are still tracked, and linked staff can be given a role from
 * the detail page (Phase 22.3). Staff with salary/expense history are
 * deactivated instead of deleted, because the history must outlive them.
 */
class Staff extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'user_id',
        'code',
        'name',
        'phone',
        'designation',
        'join_date',
        'default_basic',
        'default_allowances',
        'bank_account_hint',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'user_id' => 'integer',
            'join_date' => 'date',
            'default_basic' => 'decimal:2',
            'default_allowances' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The optional software login this person is linked to. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function salaries(): HasMany
    {
        return $this->hasMany(StaffSalary::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(StaffExpense::class);
    }
}
