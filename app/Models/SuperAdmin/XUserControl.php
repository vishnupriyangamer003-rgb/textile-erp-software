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

use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Super-Admin's side of one login (PLAN Phase 25.1).
 *
 * Deliberately NOT registered in `config/audit.php`: like every other x_*
 * table it is audited through `x_control_audits`, never `audit_logs`
 * (PLAN §6.1 principle 4).
 *
 * The row is created lazily on the first block or lockout — a login that has
 * never been blocked simply has no row.
 */
class XUserControl extends Model
{
    use UsesSuperAdminConnection;

    protected $table = 'x_user_controls';

    protected $fillable = [
        'user_id',
        'blocked_reason',
        'blocked_at',
        'blocked_by',
        'failed_attempts',
        'locked_until',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'blocked_at' => 'datetime',
            'locked_until' => 'datetime',
            'failed_attempts' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
