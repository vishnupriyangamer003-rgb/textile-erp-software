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

namespace Tests\Feature\Sales;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\Godown;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sales schema, models, helper math, FK constraints, audit config, and
 * master delete-guard contract (Phase 8, M8.1–M8.2).
 */
class SalesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private Customer $customerA;

    private Product $productA;

    private Unit $m;

    private Unit $roll;

    private Godown $godownA;

    private Location $locationA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->companyB = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);

        $this->customerA = Customer::create([
            'company_id' => $this->companyA->id,
            'code' => 'CUS-01',
            'name' => 'Anand Knits',
        ]);

        $type = ProductType::create([
            'company_id' => $this->companyA->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);

        $this->godownA = Godown::create([
            'company_id' => $this->companyA->id,
            'code' => 'MAIN',
            'name' => 'Main Store',
        ]);

        $this->locationA = Location::create([
            'company_id' => $this->companyA->id,
            'godown_id' => $this->godownA->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        $this->productA = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();
    }

    private function adminOf(Company $company): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $company->id])->save();
        $user->assignRole('admin');

        return $user;
    }

    public function test_sales_tables_exist_without_finance_columns_and_with_phase9_boundary(): void
    {
        foreach ([
            'sales_orders',
            'sales_order_items',
            'sales_allocations',
            'sales_production_requirements',
            'dispatches',
            'dispatch_items',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} table must exist");

            foreach (['price', 'unit_price', 'rate', 'amount', 'total_amount', 'tax', 'gst', 'discount', 'currency'] as $forbidden) {
                $this->assertFalse(
                    Schema::hasColumn($table, $forbidden),
                    "{$table} must not contain finance column {$forbidden}",
                );
            }
        }

        $this->assertTrue(Schema::hasColumn('sales_production_requirements', 'production_order_id'));
        // Phase 8 shipped the boundary column; Phase 9 now ships the table it points at.
        $this->assertTrue(Schema::hasTable('production_orders'));
    }

    public function test_so_and_dispatch_numbers_are_unique_per_company_and_company_scoped(): void
    {
        $soA = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000001',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
        ]);

        $customerB = Customer::create([
            'company_id' => $this->companyB->id,
            'code' => 'CUS-01',
            'name' => 'Beta Buyer',
        ]);

        // Same SO number in another company is allowed
        $soB = SalesOrder::create([
            'company_id' => $this->companyB->id,
            'so_number' => 'SO-000001',
            'customer_id' => $customerB->id,
            'order_date' => '2026-12-08',
        ]);

        Dispatch::create([
            'company_id' => $this->companyA->id,
            'dispatch_number' => 'DSP-000001',
            'sales_order_id' => $soA->id,
            'customer_id' => $this->customerA->id,
            'dispatch_date' => '2026-12-08',
        ]);

        Dispatch::create([
            'company_id' => $this->companyB->id,
            'dispatch_number' => 'DSP-000001',
            'sales_order_id' => $soB->id,
            'customer_id' => $customerB->id,
            'dispatch_date' => '2026-12-08',
        ]);

        $this->assertSame(1, SalesOrder::forCompany($this->companyA->id)->count());
        $this->assertSame(0, SalesOrder::forCompany(null)->count());
        $this->assertSame(1, Dispatch::forCompany($this->companyA->id)->count());
        $this->assertSame(0, Dispatch::forCompany(null)->count());
        $this->assertTrue($soA->hasChildren());
        $this->assertTrue($soB->hasChildren());

        // Duplicate SO number in same company is rejected
        $this->expectException(QueryException::class);
        SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000001',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
        ]);
    }

    public function test_dispatch_number_duplicate_in_same_company_is_rejected(): void
    {
        $soA = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000002',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
        ]);

        Dispatch::create([
            'company_id' => $this->companyA->id,
            'dispatch_number' => 'DSP-000002',
            'sales_order_id' => $soA->id,
            'customer_id' => $this->customerA->id,
            'dispatch_date' => '2026-12-08',
        ]);

        $this->expectException(QueryException::class);
        Dispatch::create([
            'company_id' => $this->companyA->id,
            'dispatch_number' => 'DSP-000002',
            'sales_order_id' => $soA->id,
            'customer_id' => $this->customerA->id,
            'dispatch_date' => '2026-12-08',
        ]);
    }

    public function test_sales_order_item_allocation_and_requirement_helper_math(): void
    {
        $so = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000010',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
            'status' => SalesOrder::STATUS_CONFIRMED,
        ]);

        $item = SalesOrderItem::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'line_no' => 1,
            'product_id' => $this->productA->id,
            'unit_id' => $this->m->id,
            'stock_unit_id' => $this->m->id,
            'ordered_quantity' => 100,
            'stock_quantity' => 100,
            'dispatched_stock_quantity' => 25,
        ]);

        $alloc1 = SalesAllocation::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $item->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
            'allocated_stock_quantity' => 40,
            'dispatched_stock_quantity' => 10,
            'released_stock_quantity' => 5,
            'status' => SalesAllocation::STATUS_PARTIALLY_DISPATCHED,
        ]);

        SalesAllocation::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $item->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'godown_id' => $this->godownA->id,
            'allocated_stock_quantity' => 15,
            'released_stock_quantity' => 15,
            'status' => SalesAllocation::STATUS_RELEASED,
        ]);

        // Phase 9: the boundary column now carries a real FK, so the link
        // points at an actual production order.
        $productionOrder = ProductionOrder::create([
            'company_id' => $this->companyA->id,
            'order_number' => 'MO-000001',
            'method' => ProductionOrder::METHOD_ORDER_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'planned_quantity' => 30,
        ]);

        $req = SalesProductionRequirement::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $item->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'required_stock_quantity' => 50,
            'available_stock_snapshot' => 20,
            'allocated_stock_snapshot' => 25,
            'shortfall_quantity' => 30,
            'fulfilled_quantity' => 12,
            'status' => SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
            'production_order_id' => $productionOrder->id,
        ]);

        $this->assertSame(25.0, $alloc1->remainingQuantity());
        $this->assertSame(25.0, $item->activeAllocatedStockQuantity());
        $this->assertSame(75.0, $item->remainingToDispatch());
        $this->assertSame(50.0, $item->unallocatedRemainingToDispatch());
        $this->assertSame(50.0, $item->remainingToAllocate());
        $this->assertSame(18.0, $req->remainingShortfall());
        $this->assertSame(18.0, $item->pendingProductionQuantity());

        // Clamped >= 0.0
        $item->dispatched_stock_quantity = 120;
        $this->assertSame(0.0, $item->remainingToDispatch());
        $this->assertSame(0.0, $item->unallocatedRemainingToDispatch());
    }

    public function test_foreign_keys_restrict_transactional_deletes(): void
    {
        $so = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000020',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
            'status' => SalesOrder::STATUS_CONFIRMED,
        ]);

        $soItem = SalesOrderItem::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'line_no' => 1,
            'product_id' => $this->productA->id,
            'unit_id' => $this->m->id,
            'stock_unit_id' => $this->m->id,
            'ordered_quantity' => 50,
            'stock_quantity' => 50,
        ]);

        $allocation = SalesAllocation::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $soItem->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
            'allocated_stock_quantity' => 20,
            'status' => SalesAllocation::STATUS_ACTIVE,
        ]);

        $pkg = InventoryPackage::create([
            'company_id' => $this->companyA->id,
            'package_code' => 'PKG-SAL-1',
            'package_type_id' => $this->roll->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 20,
            'available_quantity' => 20,
            'status' => InventoryPackage::STATUS_OPEN,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
        ]);

        $dispatch = Dispatch::create([
            'company_id' => $this->companyA->id,
            'dispatch_number' => 'DSP-000020',
            'sales_order_id' => $so->id,
            'customer_id' => $this->customerA->id,
            'dispatch_date' => '2026-12-08',
        ]);

        DispatchItem::create([
            'company_id' => $this->companyA->id,
            'dispatch_id' => $dispatch->id,
            'sales_order_item_id' => $soItem->id,
            'sales_allocation_id' => $allocation->id,
            'line_no' => 1,
            'product_id' => $this->productA->id,
            'unit_id' => $this->m->id,
            'stock_unit_id' => $this->m->id,
            'dispatched_quantity' => 10,
            'stock_quantity' => 10,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
            'inventory_package_id' => $pkg->id,
        ]);

        foreach ([
            fn () => $this->customerA->forceDelete(),
            fn () => $this->productA->delete(),
            fn () => $this->m->delete(),
            fn () => $this->locationA->delete(),
            fn () => $this->godownA->delete(),
            fn () => $pkg->delete(),
            fn () => $allocation->delete(),
            fn () => $soItem->delete(),
            fn () => $so->forceDelete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected QueryException due to restrictOnDelete FK.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_controller_delete_guards_block_sales_referenced_product_godown_location_and_unit(): void
    {
        $admin = $this->adminOf($this->companyA);

        $customUnit = Unit::create([
            'unit_category_id' => $this->m->unit_category_id,
            'code' => 'SLYD',
            'name' => 'Sales Yard',
            'symbol' => 'syd',
        ]);

        $so = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000030',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
            'status' => SalesOrder::STATUS_CONFIRMED,
        ]);

        $soItem = SalesOrderItem::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'line_no' => 1,
            'product_id' => $this->productA->id,
            'unit_id' => $customUnit->id,
            'stock_unit_id' => $this->m->id,
            'ordered_quantity' => 10,
            'stock_quantity' => 10,
        ]);

        SalesAllocation::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $soItem->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
            'allocated_stock_quantity' => 5,
            'status' => SalesAllocation::STATUS_ACTIVE,
        ]);

        $this->actingAs($admin)
            ->delete("/masters/products/{$this->productA->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($this->productA->fresh());

        $this->actingAs($admin)
            ->delete("/inventory/locations/{$this->locationA->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($this->locationA->fresh());

        $this->actingAs($admin)
            ->delete("/inventory/godowns/{$this->godownA->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($this->godownA->fresh());

        $this->actingAs($admin)
            ->delete("/units/{$customUnit->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($customUnit->fresh());
    }

    public function test_all_six_sales_models_are_registered_in_audit_config_and_emit_audit_logs(): void
    {
        $expected = [
            SalesOrder::class => 'sales_order',
            SalesOrderItem::class => 'sales_order_item',
            SalesAllocation::class => 'sales_allocation',
            SalesProductionRequirement::class => 'sales_production_requirement',
            Dispatch::class => 'dispatch',
            DispatchItem::class => 'dispatch_item',
        ];

        $auditable = config('audit.auditable', []);
        $morphMap = config('audit.morph_map', []);

        foreach ($expected as $class => $alias) {
            $this->assertContains($class, $auditable);
            $this->assertSame($alias, $morphMap[$class] ?? null);
        }

        $admin = $this->adminOf($this->companyA);
        $this->actingAs($admin);

        $so = SalesOrder::create([
            'company_id' => $this->companyA->id,
            'so_number' => 'SO-000040',
            'customer_id' => $this->customerA->id,
            'order_date' => '2026-12-08',
            'status' => SalesOrder::STATUS_CONFIRMED,
        ]);

        $soItem = SalesOrderItem::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'line_no' => 1,
            'product_id' => $this->productA->id,
            'unit_id' => $this->m->id,
            'stock_unit_id' => $this->m->id,
            'ordered_quantity' => 20,
            'stock_quantity' => 20,
        ]);

        $allocation = SalesAllocation::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $soItem->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'godown_id' => $this->godownA->id,
            'allocated_stock_quantity' => 10,
            'status' => SalesAllocation::STATUS_ACTIVE,
        ]);

        $req = SalesProductionRequirement::create([
            'company_id' => $this->companyA->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $soItem->id,
            'product_id' => $this->productA->id,
            'stock_unit_id' => $this->m->id,
            'required_stock_quantity' => 10,
            'available_stock_snapshot' => 0,
            'allocated_stock_snapshot' => 10,
            'shortfall_quantity' => 10,
            'status' => SalesProductionRequirement::STATUS_PENDING,
        ]);

        $dispatch = Dispatch::create([
            'company_id' => $this->companyA->id,
            'dispatch_number' => 'DSP-000040',
            'sales_order_id' => $so->id,
            'customer_id' => $this->customerA->id,
            'dispatch_date' => '2026-12-08',
        ]);

        $dispatchItem = DispatchItem::create([
            'company_id' => $this->companyA->id,
            'dispatch_id' => $dispatch->id,
            'sales_order_item_id' => $soItem->id,
            'sales_allocation_id' => $allocation->id,
            'line_no' => 1,
            'product_id' => $this->productA->id,
            'unit_id' => $this->m->id,
            'stock_unit_id' => $this->m->id,
            'dispatched_quantity' => 10,
            'stock_quantity' => 10,
            'godown_id' => $this->godownA->id,
        ]);

        foreach ([$so, $soItem, $allocation, $req, $dispatch, $dispatchItem] as $model) {
            $this->assertSame(1, AuditLog::forModel($model)->count(), get_class($model).' must emit an audit row');
        }
    }
}
