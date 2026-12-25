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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A running usage tally for one `(company, metric, period)` (PLAN Phase 28.2).
 *
 * Deliberately NOT registered in `config/audit.php` — counters are numbers, not
 * control-plane decisions, and `x_control_audits` already records every plan
 * change that could alter what a counter means.
 *
 * ADVISORY by design: `value` makes the usage panel cheap to render, but it is
 * never the thing that refuses a write — that stays
 * `SuperAdminControlResolver::assertWithinQuota()` reading live counts. A
 * counter that drifted could therefore never lock a company out.
 *
 * `CREATED_AT` is null and the table has no `created_at`: a counter row is a
 * running total whose age belongs to `x_company_plans.started_at`, not to the
 * row that was merely incremented.
 */
class XUsageCounter extends Model
{
    use UsesSuperAdminConnection;

    public const CREATED_AT = null;

    protected $table = 'x_usage_counters';

    protected $fillable = [
        'company_id',
        'metric',
        'period',
        'value',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'updated_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
