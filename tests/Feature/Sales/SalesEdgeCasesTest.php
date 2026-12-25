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
use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\SalesProductionRequirement;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Sales\DispatchService;
use App\Support\Sales\SalesAllocationService;
use App\Support\Sales\SalesException;
use App\Support\Sales\SalesOrderService;
use App\Support\Sales\SalesProductionRequirementService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Adversarial edge cases for Phase 8 Sales: production shortfall boundary,
 * cross-unit partial dispatch math, draft dispatch deletion, and tenant guards.
 */
class SalesEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Product $fabric;

    private Godown $main;

    private Location $rackA1;

    private Unit $m;

    private Unit $roll;

    private User $operator;

    private User $manager;

    private SalesOrderService $orders;

    private SalesAllocationService $allocations;

    private SalesProductionRequirementService $requirements;

    private DispatchService $dispatches;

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
        $this->dispatches = app(DispatchService::class);
        $this->stockPosting = app(StockPostingService::class);
    }

    public function test_production_requirement_shortfall_guards_and_phase9_link_cancel_block(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
        ]);

        // SO for 100 M, allocate 30 M -> available = 20 M, remaining unallocated = 70 M, suggestedShortfall = 50 M
        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 100]],
        ], $this->operator), $this->manager);
        $soItem = $so->items->first();

        $this->allocations->allocate($soItem, [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 30,
        ], $this->operator);

        // Omitting shortfall_quantity uses suggestedShortfall = max(0, 70 - 20) = 50
        $req1 = $this->requirements->recordProductionRequirement($soItem, [], $this->operator);
        $this->assertSame(70.0, $req1->required_stock_quantity);
        $this->assertSame(20.0, $req1->available_stock_snapshot);
        $this->assertSame(30.0, $req1->allocated_stock_snapshot);
        $this->assertSame(50.0, $req1->shortfall_quantity);
        $this->assertSame(SalesProductionRequirement::STATUS_PENDING, $req1->status);
        $this->assertNull($req1->production_order_id);

        // Remaining maxRequestable = 70 - 50 = 20; requesting 25 (> 20) must fail
        try {
            $this->requirements->recordProductionRequirement($soItem, ['shortfall_quantity' => 25], $this->operator);
            $this->fail('Over-shortfall beyond unallocated remaining minus pending must be blocked.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Requesting remaining 20 succeeds; zero shortfall fails
        $req2 = $this->requirements->recordProductionRequirement($soItem, ['shortfall_quantity' => 20], $this->operator);
        $this->assertSame(70.0, $soItem->fresh()->pendingProductionQuantity());

        try {
            $this->requirements->recordProductionRequirement($soItem, ['shortfall_quantity' => 0], $this->operator);
            $this->fail('Zero shortfall must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Cancel pending req2 succeeds
        $cancelled = $this->requirements->cancelProductionRequirement($req2, $this->operator);
        $this->assertSame(SalesProductionRequirement::STATUS_CANCELLED, $cancelled->status);
        $this->assertSame(50.0, $soItem->fresh()->pendingProductionQuantity());

        // Once production_order_id is set (Phase 9 linkage), cancel is blocked (both requirement & SO).
        // Phase 9 ships `production_orders` + the real FK, so the link points at an actual order.
        $productionOrder = ProductionOrder::create([
            'company_id' => $this->company->id,
            'order_number' => 'MO-000001',
            'method' => ProductionOrder::METHOD_ORDER_BASED,
            'status' => ProductionOrder::STATUS_DRAFT,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'planned_quantity' => 50,
        ]);

        $req1->forceFill([
            'production_order_id' => $productionOrder->id,
            'status' => SalesProductionRequirement::STATUS_LINKED_TO_PRODUCTION,
        ])->save();

        try {
            $this->requirements->cancelProductionRequirement($req1, $this->operator);
            $this->fail('Cancelling a requirement linked to a production order must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        try {
            $this->orders->cancel($so, $this->manager);
            $this->fail('Cancelling an SO with a production-linked requirement must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }
    }

    public function test_cross_unit_roll_order_partial_dispatch_and_draft_delete_does_not_mutate_stock(): void
    {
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

        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 100,
        ]);

        // Order 3 ROLL = 135 M
        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->roll->id, 'ordered_quantity' => 3]],
        ], $this->operator), $this->manager);
        $soItem = $so->items->first();
        $this->assertSame(135.0, $soItem->stock_quantity);

        // Draft dispatch of 1 ROLL (45 M) then deleted -> stock untouched
        $draftToDelete = $this->dispatches->createDraft([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'dispatch_date' => '2026-12-08',
            'items' => [[
                'sales_order_item_id' => $soItem->id,
                'unit_id' => $this->roll->id,
                'dispatched_quantity' => 1,
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA1->id,
            ]],
        ], $this->operator);
        $this->dispatches->destroy($draftToDelete);

        $this->assertSame(100.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));
        $this->assertSame(0.0, $soItem->fresh()->dispatched_stock_quantity);

        // Post dispatch of 1 ROLL (45 M) -> 90 M remaining to dispatch; 55 M stock left -> shortfall = 35 M
        $realDispatch = $this->dispatches->createDraft([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'dispatch_date' => '2026-12-08',
            'items' => [[
                'sales_order_item_id' => $soItem->id,
                'unit_id' => $this->roll->id,
                'dispatched_quantity' => 1,
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA1->id,
            ]],
        ], $this->operator);
        $this->dispatches->post($realDispatch, $this->operator);

        $soItem->refresh();
        $this->assertSame(45.0, $soItem->dispatched_stock_quantity);
        $this->assertSame(90.0, $soItem->remainingToDispatch());
        $this->assertSame(55.0, $this->stockPosting->available($this->company->id, $this->fabric->id));

        $req = $this->requirements->recordProductionRequirement($soItem, [], $this->operator);
        $this->assertSame(35.0, $req->shortfall_quantity);
        $this->stockPosting->assertInvariants();
    }

    public function test_foreign_or_inactive_masters_are_rejected_across_sales_services(): void
    {
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);
        $otherCustomer = Customer::create(['company_id' => $otherCompany->id, 'code' => 'CUS-B', 'name' => 'Beta Buyer']);
        $otherGodown = Godown::create(['company_id' => $otherCompany->id, 'code' => 'BGW', 'name' => 'Beta Store']);

        try {
            $this->orders->create([
                'company_id' => $this->company->id,
                'customer_id' => $otherCustomer->id,
                'order_date' => '2026-12-08',
                'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 10]],
            ], $this->operator);
            $this->fail('Foreign customer must be rejected.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 10]],
        ], $this->operator), $this->manager);

        try {
            $this->allocations->allocate($so->items[0], [
                'godown_id' => $otherGodown->id,
                'quantity' => 5,
            ], $this->operator);
            $this->fail('Foreign godown must be rejected in allocation.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        $this->expectException(SalesException::class);
        $this->dispatches->createDraft([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'customer_id' => $otherCustomer->id,
            'dispatch_date' => '2026-12-08',
            'items' => [[
                'sales_order_item_id' => $so->items[0]->id,
                'unit_id' => $this->m->id,
                'dispatched_quantity' => 5,
                'godown_id' => $this->main->id,
            ]],
        ], $this->operator);
    }
}
