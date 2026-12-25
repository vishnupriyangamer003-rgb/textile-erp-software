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
 * A named plan a company can be put on (PLAN Phase 28.1).
 *
 * Deliberately NOT registered in `config/audit.php`: like every other x_*
 * table it is audited through `x_control_audits` (`control_area = 'plan'`),
 * never `audit_logs` (PLAN §6.1 principle 4).
 *
 * A plan is a BUNDLE of settings, not a grant of its own — `module_bundle`
 * holds a subset of {@see MODULE_KEYS} and `limits` a subset of
 * {@see LIMIT_KEYS}. Both are MERGED into the existing resolver output, where a
 * manually-set kill-switch or quota always wins (PLAN 28.3), so nothing here can
 * switch a module back on behind a Super-Admin's back.
 *
 * Plans are global (no `company_id`): every column is readable by any company's
 * control panel, and only a Super-Admin may create or edit them.
 */
class XSubscriptionPlan extends Model
{
    use UsesSuperAdminConnection;

    protected $table = 'x_subscription_plans';

    protected $fillable = [
        'code',
        'name',
        'description',
        'module_bundle',
        'limits',
        'is_active',
        'sort_order',
    ];

    /**
     * The 8 toggleable module keys a bundle may switch on (§6.5). Anything
     * else in the payload is dropped on write — a plan can never smuggle in a
     * key the control plane does not know about.
     *
     * @var list<string>
     */
    public const MODULE_KEYS = [
        'purchase', 'quality', 'formulas', 'bom', 'production', 'sales', 'wip', 'reports',
    ];

    /**
     * The `x_tenant_limits` keys a plan may set (§6.4). `null` values mean
     * "no quota", exactly as an absent `x_tenant_limits` row does today.
     *
     * @var list<string>
     */
    public const LIMIT_KEYS = [
        'max_users', 'max_branches', 'max_godowns', 'max_products',
        'max_attachment_mb', 'max_daily_orders',
    ];

    protected function casts(): array
    {
        return [
            'module_bundle' => 'array',
            'limits' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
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

    /** @return array<string, bool> module_key => enabled */
    public function bundle(): array
    {
        $raw = is_array($this->module_bundle) ? $this->module_bundle : [];

        $bundle = [];
        foreach (self::MODULE_KEYS as $key) {
            if (array_key_exists($key, $raw)) {
                $bundle[$key] = (bool) $raw[$key];
            }
        }

        return $bundle;
    }

    /** @return array<string, int|null> limit_key => quota (`null` = unlimited) */
    public function quotaLimits(): array
    {
        $raw = is_array($this->limits) ? $this->limits : [];

        $limits = [];
        foreach (self::LIMIT_KEYS as $key) {
            if (array_key_exists($key, $raw) && $raw[$key] !== null && $raw[$key] !== '') {
                $limits[$key] = max(0, (int) $raw[$key]);
            }
        }

        return $limits;
    }

    /**
     * Keep only what the control plane understands, uppercase the code and
     * clamp the sort order — so a hand-built payload can never write a bundle
     * full of unknown keys.
     *
     * @param  array<string, mixed>  $bundle
     * @param  array<string, mixed>  $limits
     * @return array{code: string, module_bundle: array<string, bool>, limits: array<string, int|null>}
     */
    public static function normalize(string $code, array $bundle, array $limits): array
    {
        $cleanBundle = [];
        foreach (self::MODULE_KEYS as $key) {
            if (array_key_exists($key, $bundle)) {
                $cleanBundle[$key] = (bool) $bundle[$key];
            }
        }

        $cleanLimits = [];
        foreach (self::LIMIT_KEYS as $key) {
            if (array_key_exists($key, $limits) && $limits[$key] !== null && $limits[$key] !== '') {
                $cleanLimits[$key] = max(0, (int) $limits[$key]);
            }
        }

        return [
            'code' => strtoupper(trim($code)),
            'module_bundle' => $cleanBundle,
            'limits' => $cleanLimits,
        ];
    }
}
