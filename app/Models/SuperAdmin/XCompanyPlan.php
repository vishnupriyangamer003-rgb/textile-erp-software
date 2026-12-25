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

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The plan a company is currently on (PLAN Phase 28.1).
 *
 * Deliberately NOT registered in `config/audit.php` — audited through
 * `x_control_audits` (`control_area = 'plan'`), never `audit_logs`.
 *
 * One row per company, so re-picking a plan updates it; the before/after
 * history lives in the audit trail. `trial_ends_at = null` means a normal
 * (non-trial) plan with no countdown.
 */
class XCompanyPlan extends Model
{
    use UsesSuperAdminConnection;

    protected $table = 'x_company_plans';

    protected $fillable = [
        'company_id',
        'plan_id',
        'started_at',
        'trial_ends_at',
        'notes',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(XSubscriptionPlan::class, 'plan_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isTrial(): bool
    {
        return $this->trial_ends_at !== null;
    }

    /**
     * Whole days left on the trial, never negative. `null` when there is no
     * trial to count down.
     */
    public function daysLeft(): ?int
    {
        if ($this->trial_ends_at === null) {
            return null;
        }

        // Whole days only (both sides floored to midnight) and cast: Carbon 3
        // returns a float, and a fractional float may not silently become an int.
        return (int) max(0, now()->startOfDay()->diffInDays($this->trial_ends_at->copy()->startOfDay(), false));
    }

    public function trialExpired(): bool
    {
        return $this->trial_ends_at !== null && $this->trial_ends_at->isPast();
    }
}
