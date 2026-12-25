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

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Throwable;

/**
 * Phase 31 — System utility pages: Coming Soon, Tenant Notices, and Super-Admin System Status.
 */
class SystemController extends Controller
{
    public function comingSoon(?string $feature = null): View
    {
        $title = $feature !== null && trim($feature) !== ''
            ? ucwords(str_replace(['-', '_'], ' ', trim($feature)))
            : 'Upcoming Module';

        return view('system.coming-soon', [
            'featureTitle' => $title,
            'featureSlug' => $feature,
        ]);
    }

    public function suspended(): View
    {
        return view('system.suspended');
    }

    public function maintenance(): View
    {
        return view('system.maintenance');
    }

    public function systemStatus(): View
    {
        $dbOk = false;
        $dbError = null;
        $ranMigrations = 0;
        $queuePendingJobs = null;
        $queueFailedJobs = null;

        try {
            DB::select('SELECT 1');
            $dbOk = true;
            $ranMigrations = (int) DB::table('migrations')->count();
            if (Schema::hasTable('jobs')) {
                $queuePendingJobs = (int) DB::table('jobs')->count();
            }
            if (Schema::hasTable('failed_jobs')) {
                $queueFailedJobs = (int) DB::table('failed_jobs')->count();
            }
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        $migrationFiles = glob(database_path('migrations/*.php')) ?: [];
        $totalMigrationFiles = count($migrationFiles);
        $pendingCount = max(0, $totalMigrationFiles - $ranMigrations);

        $freeBytes = @disk_free_space(base_path());
        $diskFreeGb = is_numeric($freeBytes) ? round(((float) $freeBytes) / 1073741824, 2) : null;

        return view('superadmin.system-status', [
            'checks' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'environment' => app()->environment(),
                'db_ok' => $dbOk,
                'db_error' => $dbError,
                'db_connection' => (string) config('database.default'),
                'migrations_ran' => $ranMigrations,
                'migrations_files' => $totalMigrationFiles,
                'migrations_pending' => $pendingCount,
                'cache_driver' => (string) config('cache.default'),
                'session_driver' => (string) config('session.driver'),
                'queue_driver' => (string) config('queue.default'),
                'queue_pending_jobs' => $queuePendingJobs,
                'queue_failed_jobs' => $queueFailedJobs,
                'storage_linked' => file_exists(public_path('storage')),
                'disk_free_gb' => $diskFreeGb,
            ],
        ]);
    }
}
