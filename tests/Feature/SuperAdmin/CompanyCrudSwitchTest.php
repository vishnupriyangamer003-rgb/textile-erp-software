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
use App\Models\Category;
use App\Models\Company;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\Unit;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyCrudSwitchTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $adminA;

    private User $adminB;

    private Product $productA;

    private InventoryPackage $packageA;

    private Category $catA;

    private ProductType $ptA;

    private Unit $metre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UnitCatalogueSeeder::class]);

        $this->companyA = Company::create(['code' => 'CRUDA', 'name' => 'Alpha Mill']);
        $this->companyB = Company::create(['code' => 'CRUDB', 'name' => 'Beta Mill']);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->adminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->adminB->assignRole('admin');

        Branch::create(['company_id' => $this->companyA->id, 'code' => 'BR-A', 'name' => 'Branch A']);

        $this->metre = Unit::where('code', 'M')->firstOrFail();
        $roll = Unit::where('code', 'ROLL')->firstOrFail();

        $this->ptA = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FG-A', 'name' => 'Finished A', 'is_finished_good' => true]);
        $this->catA = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->ptA->id, 'code' => 'FAB-A', 'name' => 'Fabric A']);

        $this->productA = Product::create([
            'company_id' => $this->companyA->id,
            'code' => 'FAB-A1',
            'name' => 'Alpha Poplin',
            'category_id' => $this->catA->id,
            'product_type_id' => $this->ptA->id,
            'base_unit_id' => $this->metre->id,
            'stock_unit_id' => $this->metre->id,
        ]);

        $this->packageA = InventoryPackage::create([
            'company_id' => $this->companyA->id,
            'package_code' => 'PKG-CRUD-1',
            'package_type_id' => $roll->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->metre->id,
            'quantity_type' => 'actual',
            'original_quantity' => 50,
            'available_quantity' => 50,
            'status' => 'open',
        ]);
    }

    public function test_only_super_admin_can_toggle_allow_crud_and_audit_is_logged(): void
    {
        $payload = [
            'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
            'operational_status' => XBusinessProfile::STATUS_ACTIVE,
            'allow_crud' => '0',
            'reason' => 'Attempting unauthorised switch',
        ];

        $this->actingAs($this->adminA)
            ->put(route('superadmin.profile.update', $this->companyA), $payload)
            ->assertForbidden();

        $this->assertTrue(app(SuperAdminControlResolver::class)->isCrudAllowed($this->companyA->id));

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.profile.update', $this->companyA), [
                'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
                'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                'allow_crud' => '0',
                'reason' => 'Audit freeze for year-end stock count',
            ])
            ->assertRedirect();

        $this->assertFalse(app(SuperAdminControlResolver::class)->isCrudAllowed($this->companyA->id));

        $audit = XControlAudit::query()
            ->where('company_id', $this->companyA->id)
            ->where('control_area', 'business_profile')
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertFalse((bool) ($audit->after_state['allow_crud'] ?? true));
    }

    public function test_crud_off_hides_mutation_buttons_keeps_reads_prints_and_exports_open_and_blocks_writes(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.profile.update', $this->companyA), [
                'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
                'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                'allow_crud' => '0',
                'reason' => 'Display-only mode',
            ])
            ->assertRedirect();

        // Mutation buttons/links are hidden from HTML even for Company Admin.
        $productsPage = $this->actingAs($this->adminA)->get(route('masters.products.index'));
        $productsPage->assertOk()
            ->assertSee('Alpha Poplin')
            ->assertDontSee(route('masters.products.create'))
            ->assertDontSee(route('masters.products.edit', $this->productA))
            ->assertDontSee('Stock adjustments');

        $this->actingAs($this->adminA)->get(route('purchase.orders.index'))
            ->assertOk()
            ->assertDontSee(route('purchase.orders.create'));

        $this->actingAs($this->adminA)->get(route('sales.orders.index'))
            ->assertOk()
            ->assertDontSee(route('sales.orders.create'));

        // Reports, printable slips, and CSV/PDF export POST keep working.
        $this->actingAs($this->adminA)->get(route('reports.index'))->assertOk();
        $this->actingAs($this->adminA)->get(route('packages.slip', $this->packageA))->assertOk();
        $export = $this->actingAs($this->adminA)->post(route('reports.export', 'stock_summary'), ['format' => 'csv']);
        $this->assertNotSame(403, $export->getStatusCode());

        // Direct POST / PUT / DELETE are blocked with 403.
        $this->actingAs($this->adminA)->post(route('masters.products.store'), [
            'code' => 'BLOCKED-1',
            'name' => 'Blocked Product',
            'category_id' => $this->catA->id,
            'product_type_id' => $this->ptA->id,
            'base_unit_id' => $this->metre->id,
            'stock_unit_id' => $this->metre->id,
        ])->assertForbidden();

        $this->actingAs($this->adminA)->put(route('masters.products.update', $this->productA), [
            'code' => 'FAB-A1',
            'name' => 'Renamed Blocked',
            'category_id' => $this->catA->id,
            'product_type_id' => $this->ptA->id,
            'base_unit_id' => $this->metre->id,
            'stock_unit_id' => $this->metre->id,
        ])->assertForbidden();

        $this->actingAs($this->adminA)->delete(route('masters.products.destroy', $this->productA))
            ->assertForbidden();

        // Company B remains completely unaffected.
        $this->flushSession();
        $this->actingAs($this->adminB)->get(route('masters.products.index'))
            ->assertOk()
            ->assertSee(route('masters.products.create'));

        $ptB = ProductType::create(['company_id' => $this->companyB->id, 'code' => 'FG-B', 'name' => 'Finished B', 'is_finished_good' => true]);
        $catB = Category::create(['company_id' => $this->companyB->id, 'product_type_id' => $ptB->id, 'code' => 'FAB-B', 'name' => 'Fabric B']);
        $this->actingAs($this->adminB)->post(route('masters.products.store'), [
            'code' => 'BETA-OK',
            'name' => 'Beta Allowed',
            'category_id' => $catB->id,
            'product_type_id' => $ptB->id,
            'base_unit_id' => $this->metre->id,
            'stock_unit_id' => $this->metre->id,
        ])->assertRedirect();

        // Switching allow_crud back ON restores Company A writes & buttons.
        $this->flushSession();
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.profile.update', $this->companyA), [
                'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
                'operational_status' => XBusinessProfile::STATUS_ACTIVE,
                'allow_crud' => '1',
                'reason' => 'Re-enable normal operations',
            ])
            ->assertRedirect();

        $this->flushSession();
        $this->actingAs($this->adminA)->get(route('masters.products.index'))
            ->assertOk()
            ->assertSee(route('masters.products.create'));
    }
}
