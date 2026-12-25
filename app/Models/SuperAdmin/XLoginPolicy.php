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
 * Super-Admin's per-company sign-in rules (PLAN Phase 26.1).
 *
 * Deliberately NOT registered in `config/audit.php`: like every other x_*
 * table it is audited through `x_control_audits`, never `audit_logs`
 * (PLAN §6.1 principle 4).
 *
 * A company with NO row runs on {@see DEFAULTS} — the resolver never writes,
 * so opening the control panel (or logging in) can never create rows as a side
 * effect. The row is materialised on the first save by LoginPolicyService.
 */
class XLoginPolicy extends Model
{
    use UsesSuperAdminConnection;

    protected $table = 'x_login_policies';

    protected $fillable = [
        'company_id',
        'password_min_length',
        'password_expiry_days',
        'lockout_attempts',
        'lockout_minutes',
        'session_minutes',
        'allow_remember_me',
        'require_change_on_first_login',
        'updated_by',
    ];

    /**
     * Column defaults — the four graceful safe-default rules of PLAN §6.1
     * (null company, `<= 0`, table missing, no row) all land here.
     *
     * @var array<string, int|bool|null>
     */
    public const DEFAULTS = [
        'password_min_length' => 8,
        'password_expiry_days' => null,
        'lockout_attempts' => 5,
        'lockout_minutes' => 15,
        'session_minutes' => 120,
        'allow_remember_me' => true,
        'require_change_on_first_login' => false,
    ];

    /**
     * `[min, max]` clamps, enforced by the FormRequest AND by LoginPolicyService
     * so a hand-built payload cannot write an absurd value.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const CLAMPS = [
        'password_min_length' => [6, 64],
        'password_expiry_days' => [1, 3650],
        'lockout_attempts' => [3, 20],
        'lockout_minutes' => [1, 1440],
        'session_minutes' => [5, 1440],
    ];

    protected function casts(): array
    {
        return [
            'password_min_length' => 'integer',
            'password_expiry_days' => 'integer',
            'lockout_attempts' => 'integer',
            'lockout_minutes' => 'integer',
            'session_minutes' => 'integer',
            'allow_remember_me' => 'boolean',
            'require_change_on_first_login' => 'boolean',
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

    /**
     * The normalized bundle the resolver caches and every enforcement point reads.
     *
     * @return array{
     *     password_min_length: int,
     *     password_expiry_days: ?int,
     *     lockout_attempts: int,
     *     lockout_minutes: int,
     *     session_minutes: int,
     *     allow_remember_me: bool,
     *     require_change_on_first_login: bool,
     * }
     */
    public function toPolicy(): array
    {
        return [
            'password_min_length' => (int) $this->password_min_length,
            'password_expiry_days' => $this->password_expiry_days === null ? null : (int) $this->password_expiry_days,
            'lockout_attempts' => (int) $this->lockout_attempts,
            'lockout_minutes' => (int) $this->lockout_minutes,
            'session_minutes' => (int) $this->session_minutes,
            'allow_remember_me' => (bool) $this->allow_remember_me,
            'require_change_on_first_login' => (bool) $this->require_change_on_first_login,
        ];
    }

    /**
     * @return array<string, int|bool|null>
     */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    /**
     * Clamp one numeric field into its allowed range; `null` is only legal for
     * the nullable columns and falls back to the default everywhere else.
     */
    public static function clamp(string $key, mixed $value): int|bool|null
    {
        if (! array_key_exists($key, self::DEFAULTS)) {
            return null;
        }

        if ($value === null || $value === '') {
            return self::DEFAULTS[$key];
        }

        if (! array_key_exists($key, self::CLAMPS)) {
            return (bool) $value;
        }

        [$min, $max] = self::CLAMPS[$key];

        return max($min, min($max, (int) $value));
    }
}
