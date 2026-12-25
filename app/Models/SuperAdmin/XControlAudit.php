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
use LogicException;

/**
 * Append-only immutable audit log for Super-Admin x_* control changes.
 */
class XControlAudit extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const UPDATED_AT = null;

    protected $table = 'x_control_audits';

    protected $fillable = [
        'company_id',
        'actor_id',
        'control_area',
        'action',
        'before_state',
        'after_state',
        'reason',
        'ip_address',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_state' => 'array',
            'after_state' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): void {
            throw new LogicException('Super-Admin control audit rows are append-only and cannot be updated.');
        });

        static::deleting(static function (): void {
            throw new LogicException('Super-Admin control audit rows are append-only and cannot be deleted.');
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
