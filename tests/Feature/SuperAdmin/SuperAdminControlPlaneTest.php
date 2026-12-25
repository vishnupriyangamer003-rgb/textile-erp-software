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

use App\Models\Branch;
use App\Models\Company;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminControlService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class SuperAdminControlPlaneTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $companyAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->companyB = Company::create(['name' => 'Beta Spinning', 'code' => 'BET']);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->companyAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->companyAdmin->assignRole('admin');
    }

    public function test_x_control_tables_exist_and_audit_rows_are_immutable(): void
    {
        foreach ([
            'x_business_profiles',
            'x_module_toggles',
            'x_tenant_limits',
            'x_rule_overrides',
            'x_control_audits',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }

        $audit = XControlAudit::create([
            'company_id' => $this->companyA->id,
            'actor_id' => $this->superAdmin->id,
            'control_area' => 'business_profile',
            'action' => 'created',
            'before_state' => null,
            'after_state' => ['business_mode' => 'b2b_wholesale'],
            'reason' => 'Initial B2B switch',
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $audit->update(['reason' => 'Tampered']);
    }

    public function test_only_super_admin_can_access_control_plane_routes(): void
    {
        $this->get('/superadmin')->assertRedirect('/login');

        foreach (['viewer', 'operator', 'manager', 'admin'] as $role) {
            $user = User::factory()->create(['company_id' => $this->companyA->id]);
            $user->assignRole($role);

            $this->actingAs($user)->get('/superadmin')->assertForbidden();
            $this->actingAs($user)->get("/superadmin/companies/{$this->companyA->id}")->assertForbidden();
            $this->actingAs($user)->put("/superadmin/companies/{$this->companyA->id}/profile", [
                'business_mode' => 'b2b_wholesale',
                'operational_status' => 'active',
                'reason' => 'Unauthorized',
            ])->assertForbidden();
        }

        foreach (['/dashboard', '/profile', '/organisation/companies'] as $millPage) {
            $this->actingAs($this->companyAdmin)
                ->get($millPage)
                ->assertOk()
                ->assertDontSee('Super-Admin Control')
                ->assertDontSee('Platform Control')
                ->assertDontSee('/super-admin')
                ->assertDontSee('/superadmin');
        }

        $this->actingAs($this->companyAdmin)->get('/profile/sessions')->assertForbidden();

        $superDashboard = $this->actingAs($this->superAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('All Companies')
            ->assertSee('Companies');

        $this->assertSame(1, substr_count($superDashboard->getContent(), 'Platform Control'));

        $this->actingAs($this->superAdmin)
            ->get('/superadmin')
            ->assertOk()
            ->assertSee('Alpha Textiles')
            ->assertSee('Beta Spinning');
    }

    public function test_super_admin_updates_business_profile_limits_and_rules_with_audits(): void
    {
        $this->actingAs($this->superAdmin)
            ->put("/superadmin/companies/{$this->companyA->id}/profile", [
                'business_mode' => XBusinessProfile::MODE_B2B_WHOLESALE,
                'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                'min_bulk_order_qty' => '250',
                'require_pack_only_dispatch' => '1',
                'require_partner_approval' => '1',
                'reason' => 'Switch Alpha to B2B bulk mode',
            ])
            ->assertRedirect("/superadmin/companies/{$this->companyA->id}")
            ->assertSessionHas('success');

        $this->actingAs($this->superAdmin)
            ->put("/superadmin/companies/{$this->companyA->id}/rules", [
                'max_wastage_pct' => '4.5',
                'formula_precision' => '4',
                'po_prefix' => 'B2B-PO-',
                'mo_prefix' => 'B2B-MO-',
                'so_prefix' => 'B2B-SO-',
                'approval_qty_threshold' => '500',
                'require_qc_before_issue' => '1',
                'strict_reservation_before_dispatch' => '1',
                'reason' => 'Tighten wastage & QC rules',
            ])
            ->assertRedirect("/superadmin/companies/{$this->companyA->id}")
            ->assertSessionHas('success');

        $resolvedA = app(SuperAdminControlResolver::class)->forCompany($this->companyA->id);
        $resolvedB = app(SuperAdminControlResolver::class)->forCompany($this->companyB->id);

        $this->assertSame(XBusinessProfile::MODE_B2B_WHOLESALE, $resolvedA['business_mode']);
        $this->assertTrue($resolvedA['require_pack_only_dispatch']);
        $this->assertSame(4.5, $resolvedA['rules']['max_wastage_pct']);
        $this->assertSame('B2B-PO-', $resolvedA['rules']['po_prefix']);
        $this->assertTrue($resolvedA['rules']['require_qc_before_issue']);

        // Company B stays untouched.
        $this->assertSame(XBusinessProfile::MODE_STANDARD_MILL, $resolvedB['business_mode']);
        $this->assertFalse($resolvedB['rules']['require_qc_before_issue']);

        $this->assertSame(2, XControlAudit::where('company_id', $this->companyA->id)->count());
    }

    public function test_module_kill_switch_blocks_disabled_module_for_target_company_only(): void
    {
        $this->actingAs($this->superAdmin)
            ->put("/superadmin/companies/{$this->companyA->id}/modules", [
                'modules' => [
                    'quality' => '1',
                    'formulas' => '1',
                    'bom' => '1',
                    'production' => '1',
                    'sales' => '1',
                    'wip' => '1',
                    'reports' => '1',
                ],
                'disabled_reasons' => [
                    'purchase' => 'Not included in current plan',
                ],
                'reason' => 'Disable purchase for Alpha',
            ])
            ->assertRedirect("/superadmin/companies/{$this->companyA->id}");

        $this->actingAs($this->companyAdmin)
            ->withSession(['current_company_id' => $this->companyA->id])
            ->get('/purchase/orders')
            ->assertForbidden();

        $this->actingAs($this->companyAdmin)
            ->withSession(['current_company_id' => $this->companyA->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Purchase &amp; GRN', false);

        // Company B still accesses Purchase normally.
        $adminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $adminB->assignRole('admin');

        $this->actingAs($adminB)
            ->withSession(['current_company_id' => $this->companyB->id])
            ->get('/purchase/orders')
            ->assertOk();
    }

    public function test_read_only_freeze_and_suspended_modes_enforce_access_rules(): void
    {
        $service = app(SuperAdminControlService::class);

        $service->updateBusinessProfile($this->companyA, [
            'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
            'operational_status' => XBusinessProfile::STATUS_READ_ONLY_FREEZE,
        ], $this->superAdmin, 'Year-end freeze');

        $this->actingAs($this->companyAdmin)
            ->withSession(['current_company_id' => $this->companyA->id])
            ->get('/inventory/godowns')
            ->assertOk();

        $this->actingAs($this->companyAdmin)
            ->withSession(['current_company_id' => $this->companyA->id])
            ->post('/inventory/godowns', ['code' => 'FRZ', 'name' => 'Freeze Store'])
            ->assertForbidden();

        // Super-Admin console remains reachable so platform control can unfreeze.
        $this->actingAs($this->superAdmin)
            ->withSession(['current_company_id' => $this->companyA->id])
            ->get("/superadmin/companies/{$this->companyA->id}")
            ->assertOk();

        $service->updateBusinessProfile($this->companyA, [
            'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
            'operational_status' => XBusinessProfile::STATUS_SUSPENDED,
        ], $this->superAdmin, 'Suspend account');

        $this->actingAs($this->companyAdmin)
            ->withSession(['current_company_id' => $this->companyA->id])
            ->get('/inventory/godowns')
            ->assertForbidden();
    }

    public function test_tenant_quotas_block_creating_records_above_limit(): void
    {
        $this->actingAs($this->superAdmin)
            ->put("/superadmin/companies/{$this->companyA->id}/limits", [
                'max_branches' => '1',
                'max_godowns' => '1',
                'max_products' => '1',
                'reason' => 'Starter plan limits',
            ])
            ->assertRedirect("/superadmin/companies/{$this->companyA->id}");

        $type = ProductType::create([
            'company_id' => $this->companyA->id,
            'code' => 'YRN',
            'name' => 'Yarn',
            'is_active' => true,
        ]);

        // 1st branch, godown, product succeed.
        $this->actingAs($this->companyAdmin)
            ->post('/organisation/branches', ['code' => 'BR1', 'name' => 'Branch One'])
            ->assertRedirect('/organisation/branches')
            ->assertSessionHas('success');

        $this->actingAs($this->companyAdmin)
            ->post('/inventory/godowns', ['code' => 'GD1', 'name' => 'Godown One'])
            ->assertRedirect('/inventory/godowns')
            ->assertSessionHas('success');

        $this->actingAs($this->companyAdmin)
            ->post('/masters/products', [
                'product_type_id' => $type->id,
                'code' => 'PRD1',
                'name' => 'Product One',
            ])
            ->assertRedirect('/masters/products')
            ->assertSessionHas('success');

        // 2nd record of each is blocked with friendly quota error.
        $this->actingAs($this->companyAdmin)
            ->post('/organisation/branches', ['code' => 'BR2', 'name' => 'Branch Two'])
            ->assertSessionHas('error');

        $this->actingAs($this->companyAdmin)
            ->post('/inventory/godowns', ['code' => 'GD2', 'name' => 'Godown Two'])
            ->assertSessionHas('error');

        $this->actingAs($this->companyAdmin)
            ->post('/masters/products', [
                'product_type_id' => $type->id,
                'code' => 'PRD2',
                'name' => 'Product Two',
            ])
            ->assertSessionHas('error');

        $this->assertSame(1, Branch::forCompany($this->companyA->id)->count());
        $this->assertSame(1, Godown::forCompany($this->companyA->id)->count());
        $this->assertSame(1, Product::forCompany($this->companyA->id)->count());
    }

    public function test_developer_super_admin_login_portal_and_company_branch_filter(): void
    {
        $this->get('/super-admin')
            ->assertOk()
            ->assertSee('Developer Sign In')
            ->assertSee('assets/superadmin-bg.jpg', false)
            ->assertSee('assets/developer-logo.png', false);

        // Regular Company Admin is rejected when submitting mill credentials as guest to /super-admin.
        $this->post('/super-admin', [
            'email' => $this->companyAdmin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Visiting /super-admin while already signed in as a Mill admin renders the switcher login (200, never 403)
        // and submitting valid super-admin credentials switches the session cleanly.
        $this->actingAs($this->companyAdmin)
            ->get('/super-admin')
            ->assertOk()
            ->assertSee('Currently signed in as')
            ->assertSee('Developer Sign In');

        $this->actingAs($this->companyAdmin)
            ->post('/super-admin', [
                'email' => $this->superAdmin->email,
                'password' => 'password',
            ])->assertRedirect('/superadmin');
        $this->assertAuthenticatedAs($this->superAdmin);

        // Developer Super-Admin signs in and lands on /superadmin Control Plane.
        $this->post('/super-admin', [
            'email' => $this->superAdmin->email,
            'password' => 'password',
        ])->assertRedirect('/superadmin');
        $this->assertAuthenticatedAs($this->superAdmin);

        // Filter /superadmin by Branch and Business Mode.
        $branchA = Branch::create(['company_id' => $this->companyA->id, 'code' => 'UNIT-A', 'name' => 'Tiruppur Unit']);
        Branch::create(['company_id' => $this->companyB->id, 'code' => 'UNIT-B', 'name' => 'Erode Unit']);

        $filtered = $this->actingAs($this->superAdmin)
            ->get("/superadmin?branch_id={$branchA->id}")
            ->assertOk()
            ->assertSee('Alpha Textiles')
            ->assertSee('UNIT-A');

        // Verify the filtered table body excludes Beta Spinning & UNIT-B (sidebar/filter dropdown still list all).
        preg_match('/<tbody>(.*?)<\/tbody>/s', $filtered->getContent(), $tbodyMatch);
        $this->assertStringContainsString('Alpha Textiles', $tbodyMatch[1] ?? '');
        $this->assertStringNotContainsString('Beta Spinning', $tbodyMatch[1] ?? '');
        $this->assertStringNotContainsString('UNIT-B', $tbodyMatch[1] ?? '');
    }
}
