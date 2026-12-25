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

class XTenantLimit extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    protected $table = 'x_tenant_limits';

    protected $fillable = [
        'company_id',
        'max_users',
        'max_branches',
        'max_godowns',
        'max_products',
        'max_attachment_mb',
        'max_daily_orders',
        'allow_negative_stock_exception',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'max_users' => 'integer',
            'max_branches' => 'integer',
            'max_godowns' => 'integer',
            'max_products' => 'integer',
            'max_attachment_mb' => 'integer',
            'max_daily_orders' => 'integer',
            'allow_negative_stock_exception' => 'boolean',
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
