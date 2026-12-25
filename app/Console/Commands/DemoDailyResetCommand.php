<?php

namespace App\Console\Commands;

use App\Support\Demo\DemoDailyResetService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DemoDailyResetCommand extends Command
{
    protected $signature = 'demo:daily-reset {--force : Reset immediately even if already reset today}';

    protected $description = 'Reset demo data back to the default seed when the calendar day changes (or with --force).';

    public function handle(DemoDailyResetService $service): int
    {
        if ($this->option('force')) {
            $service->resetNow();
            Cache::store('database')->forever(
                DemoDailyResetService::DATE_CACHE_KEY,
                now()->toDateString(),
            );
            $this->info('Demo database forcefully reset to default seed.');

            return self::SUCCESS;
        }

        $didReset = $service->ensureResetForToday(allowInTests: true);
        $this->info($didReset
            ? 'New day detected — demo database reset to default seed.'
            : 'Same day — existing demo data kept.');

        return self::SUCCESS;
    }
}
