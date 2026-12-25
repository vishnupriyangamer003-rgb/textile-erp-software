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

class XBusinessProfile extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const MODE_STANDARD_MILL = 'standard_mill';

    public const MODE_B2B_WHOLESALE = 'b2b_wholesale';

    public const MODE_JOB_WORK = 'job_work';

    public const MODES = [
        self::MODE_STANDARD_MILL,
        self::MODE_B2B_WHOLESALE,
        self::MODE_JOB_WORK,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_READ_ONLY_FREEZE = 'read_only_freeze';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_READ_ONLY_FREEZE,
        self::STATUS_SUSPENDED,
    ];

    protected $table = 'x_business_profiles';

    protected $fillable = [
        'company_id',
        'business_mode',
        'operational_status',
        'allow_crud',
        'min_bulk_order_qty',
        'require_pack_only_dispatch',
        'require_partner_approval',
        'custom_labels',
        'notes',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'min_bulk_order_qty' => 'decimal:6',
            'allow_crud' => 'boolean',
            'require_pack_only_dispatch' => 'boolean',
            'require_partner_approval' => 'boolean',
            'custom_labels' => 'array',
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
