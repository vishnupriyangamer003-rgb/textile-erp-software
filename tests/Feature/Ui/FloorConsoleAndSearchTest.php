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

namespace Tests\Feature\Ui;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Department;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FloorConsoleAndSearchTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $adminA;

    private Product $productA;

    private InventoryPackage $packageA;

    private InventoryPackage $packageB;

    private ProductionOrder $orderA;

    private ProductionOrder $orderB;

    private PurchaseOrder $poA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UnitCatalogueSeeder::class]);

        $this->companyA = Company::create(['code' => 'COMPA', 'name' => 'Alpha Textiles']);
        $this->companyB = Company::create(['code' => 'COMPB', 'name' => 'Beta Mills']);

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $branchA = Branch::create(['company_id' => $this->companyA->id, 'code' => 'BR-A', 'name' => 'Main Mill']);
        $branchB = Branch::create(['company_id' => $this->companyB->id, 'code' => 'BR-B', 'name' => 'Other Mill']);
        $deptA = Department::create(['company_id' => $this->companyA->id, 'branch_id' => $branchA->id, 'code' => 'DEP-A', 'name' => 'Weaving']);
        $deptB = Department::create(['company_id' => $this->companyB->id, 'branch_id' => $branchB->id, 'code' => 'DEP-B', 'name' => 'Weaving']);

        $ptA = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FG-A', 'name' => 'Finished Goods', 'is_finished_good' => true]);
        $ptB = ProductType::create(['company_id' => $this->companyB->id, 'code' => 'FG-B', 'name' => 'Finished Goods', 'is_finished_good' => true]);
        $catA = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $ptA->id, 'code' => 'FAB-A', 'name' => 'Fabric']);
        $catB = Category::create(['company_id' => $this->companyB->id, 'product_type_id' => $ptB->id, 'code' => 'FAB-B', 'name' => 'Fabric']);

        $metre = Unit::where('code', 'M')->firstOrFail();
        $roll = Unit::where('code', 'ROLL')->firstOrFail();

        $this->productA = Product::create([
            'company_id' => $this->companyA->id,
            'code' => 'PROD-ALPHA-1',
            'name' => 'Alpha Cotton Twill',
            'category_id' => $catA->id,
            'product_type_id' => $ptA->id,
            'base_unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
        ]);

        $variantA = ProductVariant::create([
            'company_id' => $this->companyA->id,
            'product_id' => $this->productA->id,
            'sku' => 'SKU-TWILL-NAVY',
            'name' => 'Navy 60in',
            'barcode' => '890123456001',
            'combination' => ['colour' => 'Navy'],
            'combo_hash' => sha1('colour=Navy'),
        ]);

        $productB = Product::create([
            'company_id' => $this->companyB->id,
            'code' => 'PROD-BETA-1',
            'name' => 'Beta Secret Silk',
            'category_id' => $catB->id,
            'product_type_id' => $ptB->id,
            'base_unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
        ]);

        $this->packageA = InventoryPackage::create([
            'company_id' => $this->companyA->id,
            'package_code' => 'PKG-ALPHA-101',
            'package_type_id' => $roll->id,
            'product_id' => $this->productA->id,
            'product_variant_id' => $variantA->id,
            'stock_unit_id' => $metre->id,
            'quantity_type' => 'actual',
            'original_quantity' => 50,
            'available_quantity' => 50,
            'status' => 'open',
        ]);

        $this->packageB = InventoryPackage::create([
            'company_id' => $this->companyB->id,
            'package_code' => 'PKG-BETA-999',
            'package_type_id' => $roll->id,
            'product_id' => $productB->id,
            'stock_unit_id' => $metre->id,
            'quantity_type' => 'actual',
            'original_quantity' => 30,
            'available_quantity' => 30,
            'status' => 'open',
        ]);

        $this->orderA = ProductionOrder::create([
            'company_id' => $this->companyA->id,
            'order_number' => 'MO-ALPHA-01',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_IN_PROGRESS,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $metre->id,
            'planned_quantity' => 120,
            'department_id' => $deptA->id,
        ]);

        $this->orderB = ProductionOrder::create([
            'company_id' => $this->companyB->id,
            'order_number' => 'MO-BETA-99',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $productB->id,
            'stock_unit_id' => $metre->id,
            'planned_quantity' => 80,
            'department_id' => $deptB->id,
        ]);

        $supplierA = Supplier::create(['company_id' => $this->companyA->id, 'code' => 'SUP-A', 'name' => 'Yarn Traders']);
        $this->poA = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'branch_id' => $branchA->id,
            'po_number' => 'PO-ALPHA-55',
            'supplier_id' => $supplierA->id,
            'order_date' => '2026-12-09',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        $godownA = Godown::create(['company_id' => $this->companyA->id, 'code' => 'GW-A', 'name' => 'Store A']);
        $locationA = Location::create(['company_id' => $this->companyA->id, 'godown_id' => $godownA->id, 'code' => 'R1', 'name' => 'Rack 1']);
        StockBalance::create([
            'company_id' => $this->companyA->id,
            'product_id' => $this->productA->id,
            'godown_id' => $godownA->id,
            'location_id' => $locationA->id,
            'quantity' => 4,
            'reserved' => 1,
        ]);

        $grnA = GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'branch_id' => $branchA->id,
            'grn_number' => 'GRN-ALPHA-1',
            'supplier_id' => $supplierA->id,
            'receipt_date' => '2026-12-09',
            'status' => GoodsReceipt::STATUS_DRAFT,
        ]);
        GoodsReceiptItem::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_id' => $grnA->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
            'received_quantity' => 10,
            'held_quantity' => 5,
        ]);
    }

    public function test_global_search_returns_company_scoped_json_and_html(): void
    {
        $json = $this->actingAs($this->adminA)
            ->getJson(route('search', ['json' => 1, 'q' => 'ALPHA']));

        $json->assertOk();
        $codes = collect($json->json('results'))->pluck('code')->all();
        $this->assertContains('PROD-ALPHA-1', $codes);
        $this->assertContains('PKG-ALPHA-101', $codes);
        $this->assertContains('MO-ALPHA-01', $codes);
        $this->assertContains('PO-ALPHA-55', $codes);

        // Cross-company isolation: Beta records never appear for Alpha user.
        $foreign = $this->actingAs($this->adminA)
            ->getJson(route('search', ['json' => 1, 'q' => 'BETA']));

        $foreign->assertOk();
        $this->assertSame([], $foreign->json('results'));

        // HTML full search view
        $html = $this->actingAs($this->adminA)->get(route('search', ['q' => 'ALPHA']));
        $html->assertOk();
        $html->assertSee('Alpha Cotton Twill');
        $html->assertSee('PKG-ALPHA-101');
    }

    public function test_global_search_respects_user_permissions(): void
    {
        $role = Role::create(['name' => 'floor_only_units', 'guard_name' => 'web']);
        $role->givePermissionTo(['units.view']);

        $limited = User::factory()->create(['company_id' => $this->companyA->id]);
        $limited->assignRole($role);

        $res = $this->actingAs($limited)
            ->getJson(route('search', ['json' => 1, 'q' => 'ALPHA']));

        $res->assertOk();
        $codes = collect($res->json('results'))->pluck('code')->all();
        $this->assertContains('PKG-ALPHA-101', $codes);
        $this->assertNotContains('PO-ALPHA-55', $codes);
        $this->assertNotContains('MO-ALPHA-01', $codes);
        $this->assertNotContains('PROD-ALPHA-1', $codes);
    }

    public function test_floor_lookup_resolves_package_and_order_and_blocks_foreign_company(): void
    {
        $this->actingAs($this->adminA)
            ->get(route('floor.lookup', ['code' => 'pkg-alpha-101']))
            ->assertRedirect(route('packages.show', $this->packageA));

        $this->actingAs($this->adminA)
            ->get(route('floor.lookup', ['code' => 'MO-ALPHA-01']))
            ->assertRedirect(route('production.orders.show', $this->orderA));

        $this->actingAs($this->adminA)
            ->get(route('floor.lookup', ['code' => 'PKG-BETA-999']))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_printable_slips_render_for_own_company_and_deny_foreign_company(): void
    {
        $this->actingAs($this->adminA)
            ->get(route('packages.slip', $this->packageA))
            ->assertOk()
            ->assertSee('PKG-ALPHA-101')
            ->assertSee('Alpha Cotton Twill');

        $this->actingAs($this->adminA)
            ->get(route('packages.slip', $this->packageB))
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->get(route('production.orders.slip', $this->orderA))
            ->assertOk()
            ->assertSee('MO-ALPHA-01')
            ->assertSee('Alpha Cotton Twill');

        $this->actingAs($this->adminA)
            ->get(route('production.orders.slip', $this->orderB))
            ->assertForbidden();
    }

    public function test_floor_console_renders_all_saved_filter_tabs(): void
    {
        $this->actingAs($this->adminA)
            ->get(route('floor.index', ['filter' => 'open_orders']))
            ->assertOk()
            ->assertSee('MO-ALPHA-01')
            ->assertDontSee('MO-BETA-99');

        $this->actingAs($this->adminA)
            ->get(route('floor.index', ['filter' => 'low_stock']))
            ->assertOk()
            ->assertSee('Alpha Cotton Twill');

        $this->actingAs($this->adminA)
            ->get(route('floor.index', ['filter' => 'qa_hold']))
            ->assertOk()
            ->assertSee('GRN-ALPHA-1');
    }
}
