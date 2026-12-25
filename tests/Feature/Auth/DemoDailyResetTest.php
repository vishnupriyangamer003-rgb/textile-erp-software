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

namespace Tests\Feature\Auth;

use App\Models\Company;
use App\Models\User;
use App\Support\Demo\DemoDailyResetService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DemoDailyResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_day_keeps_demo_changes_and_new_day_resets_to_default_seed(): void
    {
        $this->seed(DatabaseSeeder::class);

        $service = app(DemoDailyResetService::class);
        $today = now()->toDateString();

        // First check stamps today without wiping existing seeded data.
        $this->assertFalse($service->ensureResetForToday(allowInTests: true));
        $this->assertSame($today, Cache::store('database')->get(DemoDailyResetService::DATE_CACHE_KEY));

        // Simulate user adding a custom company/record during the same day.
        Company::create(['name' => 'Temp Same-Day Mill', 'code' => 'TMP1', 'is_active' => true]);
        $this->assertTrue(Company::query()->where('code', 'TMP1')->exists());

        // Same day login check keeps the added data.
        $this->assertFalse($service->ensureResetForToday(allowInTests: true));
        $this->assertTrue(Company::query()->where('code', 'TMP1')->exists());

        // Move to the next day => triggers full reset back to default seed.
        $this->travel(1)->days();
        $this->assertTrue($service->ensureResetForToday(allowInTests: true));

        $this->assertFalse(Company::query()->where('code', 'TMP1')->exists());
        $this->assertTrue(Company::query()->where('code', 'ARV')->exists());
        $this->assertTrue(User::query()->where('username', 'admin')->exists());
        $this->assertSame(now()->toDateString(), Cache::store('database')->get(DemoDailyResetService::DATE_CACHE_KEY));
    }
}
