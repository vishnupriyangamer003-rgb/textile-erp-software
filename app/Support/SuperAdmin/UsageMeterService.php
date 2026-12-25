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

namespace App\Support\SuperAdmin;

use App\Models\Product;
use App\Models\SuperAdmin\XUsageCounter;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 28.2 — cheap, ADVISORY per-company usage tallies.
 *
 * A counter row is ONE `(company_id, metric, period)` row bumped with
 * `updateOrCreate`, so the usage panel never has to COUNT a big table. It is
 * deliberately advisory: {@see SuperAdminControlResolver::assertWithinQuota()}
 * remains the only gate, reading live counts, so a counter that drifted can
 * never lock a company out of its own data.
 *
 * `users` and `products` are read live instead of from the counter (existing
 * rows predate the meter), while `orders_today`, `attachments_mb` and
 * `exports_month` — which have no cheap live equivalent — come from the
 * counter. That mix is documented on {@see snapshot()}.
 */
class UsageMeterService
{
    public const METRIC_USERS = 'users';

    public const METRIC_PRODUCTS = 'products';

    public const METRIC_ORDERS_TODAY = 'orders_today';

    public const METRIC_ATTACHMENTS_MB = 'attachments_mb';

    public const METRIC_EXPORTS_MONTH = 'exports_month';

    public const STATE_OK = 'ok';

    public const STATE_WARNING = 'warning';

    public const STATE_BLOCKED = 'blocked';

    /** Soft warning threshold — the UI turns amber from here on. */
    public const WARNING_PERCENT = 80;

    /**
     * metric => the `x_tenant_limits` key that caps it (`null` = no tenant cap).
     *
     * @var array<string, ?string>
     */
    public const LIMIT_KEYS = [
        self::METRIC_USERS => 'max_users',
        self::METRIC_PRODUCTS => 'max_products',
        self::METRIC_ORDERS_TODAY => 'max_daily_orders',
        self::METRIC_ATTACHMENTS_MB => 'max_attachment_mb',
        self::METRIC_EXPORTS_MONTH => null,
    ];

    /** @var array<string, string> */
    public const LABELS = [
        self::METRIC_USERS => 'Logins',
        self::METRIC_PRODUCTS => 'Products',
        self::METRIC_ORDERS_TODAY => 'Orders today',
        self::METRIC_ATTACHMENTS_MB => 'Attachment MB',
        self::METRIC_EXPORTS_MONTH => 'Report exports this month',
    ];

    /**
     * Bump a counter. Never throws: metering must not be able to fail the
     * business write that triggered it.
     */
    public function increment(?int $companyId, string $metric, int $by = 1): void
    {
        if ($companyId === null || $companyId <= 0 || ! array_key_exists($metric, self::LIMIT_KEYS) || $by === 0) {
            return;
        }

        try {
            if (! Schema::connection(config('superadmin.connection'))->hasTable('x_usage_counters')) {
                return;
            }

            $period = $this->periodFor($metric);

            $counter = XUsageCounter::query()->firstOrNew([
                'company_id' => $companyId,
                'metric' => $metric,
                'period' => $period,
            ]);
            $counter->value = max(0, (int) $counter->value + $by);
            $counter->save();
        } catch (QueryException) {
            // Advisory only — swallowed on purpose (see class docblock).
        }
    }

    /**
     * The `period` string for a metric. Daily metrics roll over at midnight,
     * monthly at the 1st; the rest run for the life of the company.
     */
    public function periodFor(string $metric): string
    {
        return match ($metric) {
            self::METRIC_ORDERS_TODAY => now()->format('Y-m-d'),
            self::METRIC_EXPORTS_MONTH => now()->format('Y-m'),
            default => 'total',
        };
    }

    /**
     * Everything the usage panel needs, including the soft 80% warning and the
     * hard 100% state, derived from the resolved plan limits.
     *
     * @param  array<string, mixed>  $limits  `forCompany()['limits']`
     * @return array<string, array{
     *     label: string,
     *     used: int,
     *     limit: ?int,
     *     percent: ?float,
     *     state: string,
     *     period: string,
     * }>
     */
    public function snapshot(?int $companyId, array $limits = []): array
    {
        $snapshot = [];

        foreach (self::LIMIT_KEYS as $metric => $limitKey) {
            $used = $this->current($companyId, $metric);
            $limit = $limitKey !== null && isset($limits[$limitKey]) && $limits[$limitKey] !== null
                ? (int) $limits[$limitKey]
                : null;

            $percent = $limit !== null && $limit > 0
                ? round(min(100, ($used / $limit) * 100), 1)
                : null;

            $state = self::STATE_OK;
            if ($limit !== null && $used >= $limit) {
                $state = self::STATE_BLOCKED;
            } elseif ($percent !== null && $percent >= self::WARNING_PERCENT) {
                $state = self::STATE_WARNING;
            }

            $snapshot[$metric] = [
                'label' => self::LABELS[$metric],
                'used' => $used,
                'limit' => $limit,
                'percent' => $percent,
                'state' => $state,
                'period' => $this->periodFor($metric),
            ];
        }

        return $snapshot;
    }

    /**
     * Current value for one metric. Users/products are counted live (existing
     * rows predate the meter); the rest read the counter.
     */
    public function current(?int $companyId, string $metric): int
    {
        if ($companyId === null || $companyId <= 0) {
            return 0;
        }

        if ($metric === self::METRIC_USERS) {
            return User::query()->where('company_id', $companyId)->count();
        }

        if ($metric === self::METRIC_PRODUCTS) {
            return Product::query()->forCompany($companyId)->count();
        }

        try {
            return (int) (XUsageCounter::query()
                ->where('company_id', $companyId)
                ->where('metric', $metric)
                ->where('period', $this->periodFor($metric))
                ->value('value') ?? 0);
        } catch (QueryException) {
            return 0;
        }
    }
}
