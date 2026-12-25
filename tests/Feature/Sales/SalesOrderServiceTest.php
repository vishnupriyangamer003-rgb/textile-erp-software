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

use App\Models\Company;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Sales\SalesAllocationService;
use App\Support\Sales\SalesException;
use App\Support\Sales\SalesOrderService;
use App\Support\Sales\SalesProductionRequirementService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SalesOrderService lifecycle, unit resolution, availability preview, and
 * close/cancel/delete guard contract (Phase 8, M8.2).
 */
class SalesOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Product $fabric;

    private Godown $main;

    private Location $rackA1;

    private Unit $m;

    private Unit $cm;

    private Unit $roll;

    private User $operator;

    private User $manager;

    private SalesOrderService $orders;

    private SalesAllocationService $allocations;

    private SalesProductionRequirementService $requirements;

    private StockPostingService $stockPosting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'code' => 'CUS-01',
            'name' => 'Anand Knits',
        ]);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->fabric = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->rackA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-01', 'name' => 'Rack A1']);

        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->cm = Unit::where('code', 'CM')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();

        $this->operator = User::factory()->create();
        $this->operator->forceFill(['company_id' => $this->company->id])->save();
        $this->operator->assignRole('operator');

        $this->manager = User::factory()->create();
        $this->manager->forceFill(['company_id' => $this->company->id])->save();
        $this->manager->assignRole('manager');

        $this->orders = app(SalesOrderService::class);
        $this->allocations = app(SalesAllocationService::class);
        $this->requirements = app(SalesProductionRequirementService::class);
        $this->stockPosting = app(StockPostingService::class);
    }

    public function test_create_update_confirm_and_soft_delete_reserves_so_number_permanently(): void
    {
        $so = $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'customer_po_no' => 'AK-PO-10',
            'order_date' => '2026-12-08',
            'requested_delivery_date' => '2026-12-20',
            'items' => [[
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'ordered_quantity' => 100,
            ]],
        ], $this->operator);

        $this->assertSame('SO-000001', $so->so_number);
        $this->assertSame(SalesOrder::STATUS_DRAFT, $so->status);
        $this->assertSame(100.0, $so->items[0]->stock_quantity);

        $so = $this->orders->update($so, [
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [
                ['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 50],
                ['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 25],
            ],
        ], $this->operator);

        $this->assertCount(2, $so->items);
        $this->assertSame(50.0, $so->items[0]->stock_quantity);

        // Delete draft keeps SO-000001 permanently reserved
        $this->orders->delete($so);
        $this->assertSoftDeleted('sales_orders', ['id' => $so->id]);

        $soNext = $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 30]],
        ], $this->operator);
        $this->assertNotSame('SO-000001', $soNext->so_number);

        try {
            $this->orders->create([
                'company_id' => $this->company->id,
                'so_number' => 'so-000001',
                'customer_id' => $this->customer->id,
                'order_date' => '2026-12-08',
                'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 10]],
            ], $this->operator);
            $this->fail('Reusing a soft-deleted so_number must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Confirm -> cannot edit or delete once confirmed
        $confirmed = $this->orders->confirm($soNext, $this->manager);
        $this->assertSame(SalesOrder::STATUS_CONFIRMED, $confirmed->status);
        $this->assertSame($this->manager->id, $confirmed->confirmed_by);

        try {
            $this->orders->delete($confirmed);
            $this->fail('Deleting a confirmed SO must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }
    }

    public function test_resolve_stock_unit_enforces_active_packaging_and_unit_drift_guards(): void
    {
        // 1. Inactive unit rejected even if ProductUnitSetting matches it (identity check)
        $inactiveUnit = Unit::create([
            'unit_category_id' => $this->m->unit_category_id,
            'code' => 'OLDM',
            'name' => 'Old Metre',
            'symbol' => 'om',
            'is_active' => false,
        ]);

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $inactiveUnit->id,
            'sales_unit_id' => $inactiveUnit->id,
        ]);

        try {
            $this->orders->resolveStockUnit($this->company->id, $this->fabric, $inactiveUnit->id);
            $this->fail('Inactive unit must be rejected even on identity conversion.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        ProductUnitSetting::query()->delete();

        // 2. Packaging unit refused without ProductUnitSetting + ProductUnitConversion
        try {
            $this->orders->resolveStockUnit($this->company->id, $this->fabric, $this->roll->id);
            $this->fail('Packaging unit without ProductUnitSetting must be rejected.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // 3. First SO establishes M; second SO in CM without ProductUnitSetting triggers unit drift
        $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 20]],
        ], $this->operator);

        try {
            $this->orders->resolveStockUnit($this->company->id, $this->fabric, $this->cm->id);
            $this->fail('Unit drift without ProductUnitSetting must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // 4. Configured ProductUnitSetting + ProductUnitConversion converts ROLL -> M cleanly
        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'sales_unit_id' => $this->roll->id,
            'stock_unit_id' => $this->m->id,
        ]);
        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'from_unit_id' => $this->roll->id,
            'to_unit_id' => $this->m->id,
            'factor' => 45,
            'is_active' => true,
        ]);

        $soRoll = $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->roll->id, 'ordered_quantity' => 2]],
        ], $this->operator);

        $this->assertSame(2.0, $soRoll->items[0]->ordered_quantity);
        $this->assertSame(90.0, $soRoll->items[0]->stock_quantity);
    }

    public function test_availability_preview_matches_on_hand_minus_reserved(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 100,
        ]);

        $this->stockPosting->reserve([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 35,
        ]);

        $preview = $this->orders->availabilityPreview($this->company->id, $this->fabric->id);

        $this->assertSame(100.0, $preview['on_hand']);
        $this->assertSame(35.0, $preview['reserved']);
        $this->assertSame(65.0, $preview['available']);
        $this->assertCount(1, $preview['addresses']);
        $this->assertSame(65.0, $preview['addresses'][0]['available']);
    }

    public function test_close_and_cancel_guards_enforce_clean_allocation_dispatch_and_production_state(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
        ]);

        $so = $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 60]],
        ], $this->operator);
        $so = $this->orders->confirm($so, $this->manager);
        $item = $so->items->first();

        $alloc = $this->allocations->allocate($item, [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 20,
        ], $this->operator);

        $req = $this->requirements->recordProductionRequirement($item, [
            'shortfall_quantity' => 10,
        ], $this->operator);

        // Cannot close or cancel while active allocation remains
        foreach ([
            fn () => $this->orders->close($so, $this->manager),
            fn () => $this->orders->cancel($so, $this->manager),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Close/Cancel must be blocked while active allocations exist.');
            } catch (SalesException) {
                $this->assertTrue(true);
            }
        }

        // Release allocation -> cancel succeeds and auto-cancels pending production requirement
        $this->allocations->release($alloc, 20, $this->operator);
        $cancelled = $this->orders->cancel($so, $this->manager);
        $this->assertSame(SalesOrder::STATUS_CANCELLED, $cancelled->status);
        $this->assertSame(SalesOrderItem::STATUS_CANCELLED, $cancelled->items[0]->status);
        $this->assertSame(SalesProductionRequirement::STATUS_CANCELLED, $req->fresh()->status);

        // Draft dispatch blocks cancel
        $so2 = $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 20]],
        ], $this->operator);
        $so2 = $this->orders->confirm($so2, $this->manager);

        Dispatch::create([
            'company_id' => $this->company->id,
            'dispatch_number' => 'DSP-BLOCK-1',
            'sales_order_id' => $so2->id,
            'customer_id' => $this->customer->id,
            'dispatch_date' => '2026-12-08',
            'status' => Dispatch::STATUS_DRAFT,
        ]);

        try {
            $this->orders->cancel($so2, $this->manager);
            $this->fail('Cancel must be blocked when any dispatch exists.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        try {
            $this->orders->close($so2, $this->manager);
            $this->fail('Close must be blocked when draft dispatch exists.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Remove draft dispatch -> close succeeds
        Dispatch::where('dispatch_number', 'DSP-BLOCK-1')->delete();
        $closed = $this->orders->close($so2, $this->manager);
        $this->assertSame(SalesOrder::STATUS_CLOSED, $closed->status);
        $this->assertSame(SalesOrderItem::STATUS_CLOSED, $closed->items[0]->status);
    }
}
