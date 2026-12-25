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

class XRetentionSetting extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const DEFAULT_TRASH_DAYS = 30;

    public const MIN_TRASH_DAYS = 1;

    public const MAX_TRASH_DAYS = 3650;

    protected $table = 'x_retention_settings';

    protected $fillable = [
        'company_id',
        'trash_days',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'trash_days' => 'integer',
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
