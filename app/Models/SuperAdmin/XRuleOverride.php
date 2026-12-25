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
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XRuleOverride extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    protected $table = 'x_rule_overrides';

    protected $fillable = [
        'company_id',
        'max_wastage_pct',
        'formula_precision',
        'require_qc_before_issue',
        'strict_reservation_before_dispatch',
        'po_prefix',
        'mo_prefix',
        'so_prefix',
        'approval_qty_threshold',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'max_wastage_pct' => 'decimal:4',
            'formula_precision' => 'integer',
            'require_qc_before_issue' => 'boolean',
            'strict_reservation_before_dispatch' => 'boolean',
            'approval_qty_threshold' => 'decimal:6',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
