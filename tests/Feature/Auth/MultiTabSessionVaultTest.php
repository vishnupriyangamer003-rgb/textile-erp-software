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
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTabSessionVaultTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_multiple_accounts_stay_authenticated_concurrently_per_tab(): void
    {
        $companyA = Company::create(['name' => 'Alpha Mills', 'code' => 'ALP']);
        $companyB = Company::create(['name' => 'Beta Yarns', 'code' => 'BET']);

        $superAdmin = User::factory()->create(['name' => 'Dev Super', 'company_id' => $companyA->id]);
        $superAdmin->assignRole('super-admin');

        $companyAdmin = User::factory()->create(['name' => 'Mill Admin', 'company_id' => $companyB->id]);
        $companyAdmin->assignRole('admin');

        $stranger = User::factory()->create(['name' => 'Stranger', 'company_id' => $companyA->id]);
        $stranger->assignRole('super-admin');

        // Tab 1 logs in as Developer Super-Admin.
        $this->post('/super-admin', [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertRedirect('/superadmin');

        // Tab 2 (same browser cookie!) logs in as Company Admin at /login.
        $this->get('/login')->assertOk();
        $this->post('/login', [
            'email' => $companyAdmin->email,
            'password' => 'password',
        ])->assertRedirect('/dashboard');

        // Tab 1 (using _eu=$superAdmin->id) accesses /superadmin without exposing open accounts in dropdown.
        $this->get("/superadmin?_eu={$superAdmin->id}")
            ->assertOk()
            ->assertDontSee('Switch Tab Account')
            ->assertDontSee('Open New Account Tab');

        // Tab 2 (using _eu=$companyAdmin->id) renders Mill Admin and is 403 on /superadmin & /profile/sessions.
        $this->get("/dashboard?_eu={$companyAdmin->id}")
            ->assertOk()
            ->assertSee('Mill Admin')
            ->assertDontSee('Switch Tab Account')
            ->assertDontSee('Session &amp; Login Settings', false)
            ->assertDontSee('Super-Admin Control');

        $this->get("/superadmin?_eu={$companyAdmin->id}")->assertForbidden();
        $this->get("/profile/sessions?_eu={$companyAdmin->id}")->assertForbidden();

        // Spoofing an unauthenticated user's ID in _eu is ignored.
        $this->get("/dashboard?_eu={$stranger->id}")
            ->assertOk()
            ->assertDontSee('Stranger');

        // Logging out Tab 2 keeps Tab 1's superAdmin in the vault; logging out Tab 1 leaves guest.
        $this->post('/logout', ['_eu' => $companyAdmin->id])->assertRedirect('/login');
        $this->get("/superadmin?_eu={$superAdmin->id}")->assertOk();

        $this->post('/logout', ['_eu' => $superAdmin->id])->assertRedirect('/');
        $this->assertGuest();
    }
}
