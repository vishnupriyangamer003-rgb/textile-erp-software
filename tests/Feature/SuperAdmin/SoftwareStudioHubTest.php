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

class SoftwareStudioHubTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'STDA', 'name' => 'Alpha Textiles', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'STDB', 'name' => 'Beta Spinning', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');
    }

    public function test_sidebar_replaces_super_admin_control_with_companies_submenu_for_super_admin_only(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSeeInOrder(['Platform Control', 'Companies', 'All Companies', 'Activity Log', 'Overview']);
        $response->assertDontSee('Super-Admin Control');
        $response->assertSee('Companies');
        $response->assertSee('All Companies');
        $response->assertSee('Activity Log');
        $response->assertSee(route('superadmin.studio.show', $this->companyA), false);
        $response->assertSee(route('superadmin.studio.show', $this->companyB), false);

        $companyResponse = $this->actingAs($this->adminA)->get(route('dashboard'));
        $companyResponse->assertOk();
        $companyResponse->assertDontSee('Platform Control');
        $companyResponse->assertDontSee('Super-Admin Control');
        $companyResponse->assertDontSee('All Companies');
    }

    public function test_all_companies_page_shows_single_software_studio_action_button_only(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('superadmin.index'));

        $response->assertOk();
        $response->assertSee('Software Studio');
        $response->assertSee(route('superadmin.studio.show', $this->companyA), false);
        $response->assertDontSee(route('superadmin.templates.show', $this->companyA), false);
        $response->assertDontSee('>Configure<', false);
    }

    public function test_software_studio_renders_all_eight_chip_tabs_and_company_switcher(): void
    {
        $expectedTabs = [
            'overview' => 'Business Mode &amp; Operational Freeze',
            'modules' => 'Module Kill-Switches',
            'branding' => 'Tenant Branding &amp; White-Label Theme',
            'menus' => 'Extra Sidebar Menus',
            'templates' => 'Live preview',
            'users' => 'Every login of this company',
            'database' => 'Per-Company Database Connection',
            // Phase 29 — Custom UI Studio II.
            'theme' => 'Company Theme &amp; Sign-in',
        ];

        foreach ($expectedTabs as $tab => $expectedHeading) {
            $response = $this->actingAs($this->superAdmin)
                ->get(route('superadmin.studio.show', ['company' => $this->companyA, 'tab' => $tab]));

            $response->assertOk();
            $response->assertSee('Overview &amp; Mode', false);
            $response->assertSee('Modules &amp; Limits', false);
            $response->assertSee('Branding &amp; Studio', false);
            $response->assertSee('Menus &amp; Fields', false);
            $response->assertSee('Print Templates', false);
            $response->assertSee('Users &amp; Access', false);
            $response->assertSee('Database &amp; Backups', false);
            $response->assertSee('Theme &amp; Layout', false);
            $response->assertSee('studio-company-switcher', false);
            $response->assertSee($expectedHeading, false);
        }
    }

    public function test_studio_form_submissions_preserve_active_tab_on_redirect(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.profile.update', $this->companyA), [
                '_studio_tab' => 'overview',
                'business_mode' => 'b2b_wholesale',
                'operational_status' => 'active',
                'allow_crud' => '1',
                'reason' => 'Switch to B2B mode from Studio overview tab',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->companyA, 'tab' => 'overview']));

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.templates.update', $this->companyA), [
                '_studio_tab' => 'templates',
                'doc_type' => 'grn_receipt',
                'template_preset' => 'modern_minimal_saas',
                'paper_size' => 'A4',
                'accent_color' => '#4f46e5',
                'reason' => 'Update GRN template from Studio templates tab',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->companyA, 'tab' => 'templates']));

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.store', $this->companyA), [
                '_studio_tab' => 'users',
                'name' => 'Studio Clerk',
                'email' => 'studioclerk@alpha.test',
                'role' => 'operator',
                'password' => 'StrongPass#2026!',
                'reason' => 'Create operator from Studio users tab',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->companyA, 'tab' => 'users']));
    }

    public function test_legacy_direct_superadmin_routes_remain_accessible(): void
    {
        $this->actingAs($this->superAdmin)->get(route('superadmin.show', $this->companyA))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.templates.show', $this->companyA))->assertOk();
        $this->actingAs($this->superAdmin)->get(route('superadmin.users.index', $this->companyA))->assertOk();
    }
}
