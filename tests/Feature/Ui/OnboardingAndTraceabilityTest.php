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
use App\Models\Customer;
use App\Models\Department;
use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityStandard;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Ui\OnboardingChecklistService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnboardingAndTraceabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UnitCatalogueSeeder::class]);
    }

    public function test_onboarding_checklist_tracks_live_company_progress_without_cross_company_leakage(): void
    {
        $companyA = Company::create(['code' => 'ONB-A', 'name' => 'Alpha Mill']);
        $companyB = Company::create(['code' => 'ONB-B', 'name' => 'Beta Mill']);

        $userA = User::factory()->create(['company_id' => $companyA->id]);
        $userA->assignRole('admin');

        // Seed full data in Company B — Company A must still stay at 0 / 5.
        $branchB = Branch::create(['company_id' => $companyB->id, 'code' => 'BR-B', 'name' => 'Beta Branch']);
        Godown::create(['company_id' => $companyB->id, 'code' => 'GW-B', 'name' => 'Beta Store']);
        Supplier::create(['company_id' => $companyB->id, 'code' => 'SUP-B', 'name' => 'Beta Yarn']);
        Customer::create(['company_id' => $companyB->id, 'code' => 'CUS-B', 'name' => 'Beta Buyer']);

        $service = app(OnboardingChecklistService::class);
        $this->assertSame(0, $service->evaluate($companyA->id)['completed']);

        $this->actingAs($userA)->get(route('onboarding.index'))
            ->assertOk()
            ->assertSee('0 of 5 steps completed (0%)');

        // Step 1: Company & Godowns
        $branchA = Branch::create(['company_id' => $companyA->id, 'code' => 'BR-A', 'name' => 'Main Branch']);
        $godownA = Godown::create(['company_id' => $companyA->id, 'code' => 'GW-A', 'name' => 'Main Store']);
        $this->assertSame(1, $service->evaluate($companyA->id)['completed']);

        // Step 2: Suppliers & Buyers
        $supA = Supplier::create(['company_id' => $companyA->id, 'code' => 'SUP-A', 'name' => 'Yarn Co']);
        Customer::create(['company_id' => $companyA->id, 'code' => 'CUS-A', 'name' => 'Buyer Co']);
        $this->assertSame(2, $service->evaluate($companyA->id)['completed']);

        // Step 3: Yarns & Fabrics
        $ptA = ProductType::create(['company_id' => $companyA->id, 'code' => 'RM-A', 'name' => 'Raw Material']);
        $catA = Category::create(['company_id' => $companyA->id, 'product_type_id' => $ptA->id, 'code' => 'YRN-A', 'name' => 'Yarn']);
        $kg = Unit::where('code', 'KG')->firstOrFail();
        $prodA = Product::create([
            'company_id' => $companyA->id,
            'code' => 'YRN-40S',
            'name' => '40s Combed Cotton',
            'category_id' => $catA->id,
            'product_type_id' => $ptA->id,
            'base_unit_id' => $kg->id,
            'stock_unit_id' => $kg->id,
        ]);
        $this->assertSame(3, $service->evaluate($companyA->id)['completed']);

        // Step 4: Opening Stock
        $locA = Location::create(['company_id' => $companyA->id, 'godown_id' => $godownA->id, 'code' => 'A1', 'name' => 'Rack A1']);
        StockBalance::create([
            'company_id' => $companyA->id,
            'product_id' => $prodA->id,
            'godown_id' => $godownA->id,
            'location_id' => $locA->id,
            'quantity' => 100,
            'reserved' => 0,
        ]);
        $this->assertSame(4, $service->evaluate($companyA->id)['completed']);

        // Step 5: First Order
        PurchaseOrder::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'po_number' => 'PO-ONB-1',
            'supplier_id' => $supA->id,
            'order_date' => '2026-12-09',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        $this->actingAs($userA)->get(route('onboarding.index'))
            ->assertOk()
            ->assertSee('5 of 5 steps completed (100%)')
            ->assertSee('Ready');
    }

    public function test_yarn_to_buyer_traceability_reconciles_all_stages_and_blocks_cross_company(): void
    {
        $companyA = Company::create(['code' => 'TRC-A', 'name' => 'Trace Alpha']);
        $companyB = Company::create(['code' => 'TRC-B', 'name' => 'Trace Beta']);

        $adminA = User::factory()->create(['company_id' => $companyA->id]);
        $adminA->assignRole('admin');

        $branchA = Branch::create(['company_id' => $companyA->id, 'code' => 'BR-A', 'name' => 'Mill A']);
        $branchB = Branch::create(['company_id' => $companyB->id, 'code' => 'BR-B', 'name' => 'Mill B']);
        $deptA = Department::create(['company_id' => $companyA->id, 'branch_id' => $branchA->id, 'code' => 'WEAV', 'name' => 'Weaving']);
        $godownA = Godown::create(['company_id' => $companyA->id, 'code' => 'GW-A', 'name' => 'Store A']);
        $locA = Location::create(['company_id' => $companyA->id, 'godown_id' => $godownA->id, 'code' => 'R1', 'name' => 'Rack 1']);

        $supA = Supplier::create(['company_id' => $companyA->id, 'code' => 'SUP-A', 'name' => 'Spinning Mill']);
        $custA = Customer::create(['company_id' => $companyA->id, 'code' => 'CUS-A', 'name' => 'Apparel Buyer']);

        $kg = Unit::where('code', 'KG')->firstOrFail();
        $metre = Unit::where('code', 'M')->firstOrFail();
        $roll = Unit::where('code', 'ROLL')->firstOrFail();

        $ptRm = ProductType::create(['company_id' => $companyA->id, 'code' => 'RM', 'name' => 'Raw']);
        $ptFg = ProductType::create(['company_id' => $companyA->id, 'code' => 'FG', 'name' => 'Finished', 'is_finished_good' => true]);
        $catRm = Category::create(['company_id' => $companyA->id, 'product_type_id' => $ptRm->id, 'code' => 'YRN', 'name' => 'Yarn']);
        $catFg = Category::create(['company_id' => $companyA->id, 'product_type_id' => $ptFg->id, 'code' => 'FAB', 'name' => 'Fabric']);

        $yarn = Product::create([
            'company_id' => $companyA->id,
            'code' => 'YRN-TRACE',
            'name' => 'Combed Yarn 40s',
            'category_id' => $catRm->id,
            'product_type_id' => $ptRm->id,
            'base_unit_id' => $kg->id,
            'stock_unit_id' => $kg->id,
        ]);
        $fabric = Product::create([
            'company_id' => $companyA->id,
            'code' => 'FAB-TRACE',
            'name' => 'Poplin Finish',
            'category_id' => $catFg->id,
            'product_type_id' => $ptFg->id,
            'base_unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
        ]);

        // Foreign company product & package
        $ptB = ProductType::create(['company_id' => $companyB->id, 'code' => 'FG-B', 'name' => 'Finished B', 'is_finished_good' => true]);
        $catB = Category::create(['company_id' => $companyB->id, 'product_type_id' => $ptB->id, 'code' => 'FAB-B', 'name' => 'Fabric B']);
        $prodB = Product::create([
            'company_id' => $companyB->id,
            'code' => 'FAB-B',
            'name' => 'Foreign Fabric',
            'category_id' => $catB->id,
            'product_type_id' => $ptB->id,
            'base_unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
        ]);
        $pkgB = InventoryPackage::create([
            'company_id' => $companyB->id,
            'package_code' => 'PKG-FOREIGN',
            'package_type_id' => $roll->id,
            'product_id' => $prodB->id,
            'stock_unit_id' => $metre->id,
            'quantity_type' => 'actual',
            'original_quantity' => 50,
            'available_quantity' => 50,
            'status' => 'open',
        ]);

        // 1. PO -> 2. GRN -> 3. QC -> 4. MO -> 5. Roll -> 6. Dispatch
        $po = PurchaseOrder::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'po_number' => 'PO-TRC-1',
            'supplier_id' => $supA->id,
            'order_date' => '2026-12-09',
            'status' => PurchaseOrder::STATUS_APPROVED,
        ]);
        $grn = GoodsReceipt::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'purchase_order_id' => $po->id,
            'grn_number' => 'GRN-TRC-1',
            'supplier_id' => $supA->id,
            'receipt_date' => '2026-12-09',
            'status' => GoodsReceipt::STATUS_POSTED,
        ]);
        $grnItem = GoodsReceiptItem::create([
            'company_id' => $companyA->id,
            'goods_receipt_id' => $grn->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $yarn->id,
            'unit_id' => $kg->id,
            'stock_unit_id' => $kg->id,
            'received_quantity' => 100,
        ]);

        $std = QualityStandard::create([
            'company_id' => $companyA->id,
            'code' => 'QS-TRC',
            'name' => 'Yarn Standard',
            'applies_to' => QualityStandard::APPLIES_ALL,
            'is_active' => true,
        ]);
        Inspection::create([
            'company_id' => $companyA->id,
            'inspection_number' => 'INS-TRC-1',
            'quality_standard_id' => $std->id,
            'goods_receipt_id' => $grn->id,
            'goods_receipt_item_id' => $grnItem->id,
            'product_id' => $yarn->id,
            'unit_id' => $kg->id,
            'inspected_quantity' => 100,
            'accepted_quantity' => 100,
            'status' => Inspection::STATUS_COMPLETED,
            'verdict' => 'pass',
            'inspected_at' => now(),
        ]);

        $mo = ProductionOrder::create([
            'company_id' => $companyA->id,
            'order_number' => 'MO-TRC-1',
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_IN_PROGRESS,
            'product_id' => $fabric->id,
            'stock_unit_id' => $metre->id,
            'planned_quantity' => 200,
            'department_id' => $deptA->id,
        ]);
        ProductionMaterialRequirement::create([
            'company_id' => $companyA->id,
            'production_order_id' => $mo->id,
            'product_id' => $yarn->id,
            'unit_id' => $kg->id,
            'stock_unit_id' => $kg->id,
            'required_quantity' => 50,
            'required_stock_quantity' => 50,
        ]);

        $pkg = InventoryPackage::create([
            'company_id' => $companyA->id,
            'package_code' => 'PKG-TRC-1',
            'package_type_id' => $roll->id,
            'product_id' => $fabric->id,
            'stock_unit_id' => $metre->id,
            'quantity_type' => 'actual',
            'original_quantity' => 100,
            'available_quantity' => 100,
            'status' => 'open',
        ]);

        $so = SalesOrder::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'so_number' => 'SO-TRC-1',
            'customer_id' => $custA->id,
            'order_date' => '2026-12-09',
            'status' => SalesOrder::STATUS_CONFIRMED,
        ]);
        $soItem = SalesOrderItem::create([
            'company_id' => $companyA->id,
            'sales_order_id' => $so->id,
            'line_no' => 1,
            'product_id' => $fabric->id,
            'unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
            'ordered_quantity' => 100,
            'stock_quantity' => 100,
            'status' => SalesOrderItem::STATUS_OPEN,
        ]);
        $dispatch = Dispatch::create([
            'company_id' => $companyA->id,
            'branch_id' => $branchA->id,
            'sales_order_id' => $so->id,
            'customer_id' => $custA->id,
            'dispatch_number' => 'DSP-TRC-1',
            'dispatch_date' => '2026-12-09',
            'status' => Dispatch::STATUS_POSTED,
        ]);
        DispatchItem::create([
            'company_id' => $companyA->id,
            'dispatch_id' => $dispatch->id,
            'sales_order_item_id' => $soItem->id,
            'line_no' => 1,
            'product_id' => $fabric->id,
            'unit_id' => $metre->id,
            'stock_unit_id' => $metre->id,
            'dispatched_quantity' => 100,
            'stock_quantity' => 100,
            'godown_id' => $godownA->id,
            'location_id' => $locA->id,
            'inventory_package_id' => $pkg->id,
        ]);

        DB::enableQueryLog();
        $res = $this->actingAs($adminA)->get(route('sales.dispatches.trace', $dispatch));
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $res->assertOk()
            ->assertSee('PO-TRC-1')
            ->assertSee('GRN-TRC-1')
            ->assertSee('INS-TRC-1')
            ->assertSee('MO-TRC-1')
            ->assertSee('PKG-TRC-1')
            ->assertSee('DSP-TRC-1')
            ->assertDontSee('PKG-FOREIGN');

        // Bounded query count (no N+1). Raised 35 → 36 for the Phase 28 plan
        // lookup, then 36 → 38 for the Phase 29 theme resolve: ONE schema
        // existence check + ONE row read on the first cold resolve per test
        // (the request itself is still constant, not per-row), never an N+1.
        $this->assertLessThan(38, $queryCount);

        // Package & MO trace endpoints also succeed
        $this->actingAs($adminA)->get(route('packages.trace', $pkg))->assertOk()->assertSee('DSP-TRC-1');
        $this->actingAs($adminA)->get(route('production.orders.trace', $mo))->assertOk()->assertSee('PO-TRC-1');

        // Cross-company trace denied
        $this->actingAs($adminA)->get(route('packages.trace', $pkgB))->assertForbidden();
    }

    public function test_role_handbooks_and_training_sandbox_banner_render(): void
    {
        $company = Company::create(['code' => 'HB-1', 'name' => 'Handbook Mill']);
        $user = User::factory()->create(['company_id' => $company->id]);

        $this->actingAs($user)
            ->get(route('handbooks.index'))
            ->assertOk()
            ->assertSee('Safe Training Sandbox Walkthrough')
            ->assertSee('Storekeeper')
            ->assertSee('QA Checker')
            ->assertSee('Floor Supervisor')
            ->assertSee('Sales Desk')
            ->assertSee('Mill Owner / Manager');
    }
}
