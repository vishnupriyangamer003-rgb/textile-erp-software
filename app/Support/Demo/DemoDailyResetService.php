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

namespace App\Support\Demo;

use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Keeps demo data intact for the current calendar day and resets all
 * operational/master data back to default seed state when the date changes.
 */
class DemoDailyResetService
{
    public const DATE_CACHE_KEY = 'erp_demo_daily_reset_date';

    public const TIMESTAMP_CACHE_KEY = 'erp_demo_daily_reset_at';

    /** Tables preserved across daily demo resets. */
    private const PRESERVED_TABLES = [
        'migrations',
        'cache',
        'cache_locks',
        'sessions',
        'jobs',
        'job_batches',
        'failed_jobs',
        'sqlite_sequence',
    ];

    /**
     * Checks whether the stored reset date matches today.
     * Same day => keep data. Different day => reset database to default seed.
     */
    public function ensureResetForToday(bool $allowInTests = false): bool
    {
        if (! config('demo.daily_reset', true)) {
            return false;
        }

        if (! $allowInTests && app()->runningUnitTests()) {
            return false;
        }

        if (! Schema::hasTable('cache') || ! Schema::hasTable('companies')) {
            return false;
        }

        $today = now()->toDateString();
        $store = Cache::store('database');
        $lastDate = $store->get(self::DATE_CACHE_KEY);

        if ($lastDate === $today) {
            return false;
        }

        // First-ever check on an already-seeded DB: record today without wiping,
        // unless the DB has no companies yet (in which case seed it now).
        if ($lastDate === null && Company::query()->exists()) {
            $store->forever(self::DATE_CACHE_KEY, $today);
            $store->forever(self::TIMESTAMP_CACHE_KEY, now()->toIso8601String());

            return false;
        }

        $lock = $store->lock('erp_demo_daily_reset_lock', 60);

        return (bool) $lock->block(15, function () use ($store, $today): bool {
            if ($store->get(self::DATE_CACHE_KEY) === $today) {
                return false;
            }

            $this->resetNow();
            $store->forever(self::DATE_CACHE_KEY, $today);
            $store->forever(self::TIMESTAMP_CACHE_KEY, now()->toIso8601String());

            return true;
        });
    }

    /**
     * Truncates all non-system tables and re-seeds the default demo dataset.
     */
    public function resetNow(): void
    {
        $driver = DB::getDriverName();
        $tables = $this->listTables($driver);

        $remaining = array_values(array_diff($tables, self::PRESERVED_TABLES));

        if ($driver === 'sqlite') {
            DB::statement('PRAGMA defer_foreign_keys = ON');
        }
        Schema::disableForeignKeyConstraints();

        try {
            $maxPasses = max(1, count($remaining));
            for ($pass = 0; $pass < $maxPasses && $remaining !== []; $pass++) {
                $deferred = [];
                foreach ($remaining as $table) {
                    try {
                        DB::table($table)->delete();
                    } catch (QueryException $e) {
                        $deferred[] = $table;
                    }
                }

                if (count($deferred) === count($remaining)) {
                    throw $e;
                }

                $remaining = $deferred;
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Artisan::call('db:seed', ['--force' => true]);

        // Clear app cache (without wiping the database cache marker we manage).
        if (config('cache.default') !== 'database') {
            Cache::flush();
        }
        Cache::forget('erp.nav.companies');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return list<string>
     */
    private function listTables(string $driver): array
    {
        if ($driver === 'sqlite') {
            return collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'table'"))
                ->pluck('name')
                ->map(static fn ($name): string => (string) $name)
                ->all();
        }

        return collect(Schema::getTableListing())
            ->map(static function (string $name): string {
                $parts = explode('.', $name);

                return end($parts);
            })
            ->values()
            ->all();
    }
}
