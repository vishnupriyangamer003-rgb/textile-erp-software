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
 * One "Login As" visit (PLAN Phase 27.1).
 *
 * Deliberately NOT registered in `config/audit.php`: like every other x_*
 * table it is audited through `x_control_audits` (`control_area =
 * 'impersonation'`), never `audit_logs` (PLAN §6.1 principle 4).
 *
 * `ended_at = null` means the visit is still open. The "at most one open row
 * per session" rule is enforced by `ImpersonationService` — MySQL does not
 * support the partial unique index SQLite does, so the invariant is
 * documented and enforced in code rather than assumed from the schema.
 */
class XImpersonation extends Model
{
    use UsesSuperAdminConnection;

    protected $table = 'x_impersonations';

    protected $fillable = [
        'company_id',
        'actor_id',
        'impersonated_user_id',
        'started_at',
        'ended_at',
        'end_reason',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** The real Super-Admin who is driving. */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** The login being viewed. */
    public function target(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonated_user_id');
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    /** @return array<string, mixed> */
    public function toContext(): array
    {
        return [
            'id' => $this->id,
            'company_id' => (int) $this->company_id,
            'actor_id' => (int) $this->actor_id,
            'impersonated_user_id' => (int) $this->impersonated_user_id,
            'started_at' => $this->started_at?->toDateTimeString(),
        ];
    }
}
