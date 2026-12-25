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

use App\Models\Company;
use App\Models\ProductionRoute;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;

/**
 * Explicit, safe, idempotent demo-data bootstrap for the public showcase
 * (agent/DEPLOYMENT.md §3). Never runs automatically on every boot — only
 * when invoked once, by hand or via a one-off deploy with SEED_DEMO_ON_BOOT=true.
 */
class DemoSeedCommand extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Seed the one-time public demo dataset (safe to run only once per database).';

    public function handle(): int
    {
        if (! config('demo.enabled')) {
            $this->error('DEMO_MODE is not enabled — refusing to seed demo data onto what may be a real database.');

            return self::FAILURE;
        }

        $company = Company::query()->where('is_active', true)->orderBy('id')->first()
            ?? Company::query()->orderBy('id')->first();

        if ($company === null) {
            $this->warn('No company found yet — running the base seed first (`db:seed`).');
            $this->call('db:seed', ['--force' => true]);
            $company = Company::query()->orderBy('id')->first();
        }

        if ($company === null) {
            $this->error('Base seed did not create a company — aborting demo seed.');

            return self::FAILURE;
        }

        // DemoDataSeeder creates a handful of fixed-code rows (e.g. production
        // route "POP-ROUT") that are unique per company — this is the cheap,
        // reliable "already seeded" marker so a repeat run never throws a
        // duplicate-key error or double-books demo stock.
        if (ProductionRoute::query()->where('company_id', $company->id)->where('code', 'POP-ROUT')->exists()) {
            $this->info('Demo data already present for this company — nothing to do.');

            return self::SUCCESS;
        }

        $this->call('db:seed', ['--class' => DemoDataSeeder::class, '--force' => true]);

        $this->info('Demo data seeded.');

        return self::SUCCESS;
    }
}
