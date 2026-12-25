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

namespace Tests\Feature\SuperAdmin;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminUiCssTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create([
            'code' => 'ARV',
            'name' => 'Aarav Textiles',
            'is_active' => true,
        ]);

        $this->superAdmin = User::factory()->create([
            'company_id' => $this->company->id,
            'email' => 'sa@textileerp.test',
        ]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_superadmin_css_is_registered_in_vite_manifest(): void
    {
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('resources/css/superadmin.css', $manifest);
    }

    public function test_superadmin_routes_load_dedicated_css_and_leaseflow_kpi_strip(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.index'))
            ->assertOk()
            ->assertSee('data-superadmin-ui="true"', false)
            ->assertSee('developer-logo.png', false)
            ->assertSee('superadmin-avatar.png', false)
            ->assertSee('sa-kpi-lime', false)
            ->assertSee('sa-sidebar-lime', false)
            ->assertSee('Total Companies')
            ->assertSee('Avg Live Modules');

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'overview']))
            ->assertOk()
            ->assertSee('data-superadmin-ui="true"', false);
    }

    public function test_company_dashboard_does_not_load_superadmin_ui_flag(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-superadmin-ui="true"', false)
            ->assertDontSee('sa-sidebar-lime', false);
    }
}
