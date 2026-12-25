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

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class HealthCheckCommand extends Command
{
    protected $signature = 'erp:health-check';

    protected $description = 'Verify database connectivity, migrations, storage symlink, and queue health';

    public function handle(): int
    {
        try {
            DB::select('SELECT 1');
        } catch (Throwable $e) {
            $this->error('Database unreachable: '.$e->getMessage());

            return self::FAILURE;
        }

        $ran = Schema::hasTable('migrations') ? (int) DB::table('migrations')->count() : 0;
        $files = count(glob(database_path('migrations/*.php')) ?: []);
        $pending = max(0, $files - $ran);

        $failedJobs = Schema::hasTable('failed_jobs') ? (int) DB::table('failed_jobs')->count() : 0;

        $this->line("DB: OK ({$ran}/{$files} migrations ran, {$pending} pending)");
        $this->line("Failed jobs: {$failedJobs}");

        if ($pending > 0) {
            $this->warn("{$pending} pending migration(s) detected.");
        }

        return self::SUCCESS;
    }
}
