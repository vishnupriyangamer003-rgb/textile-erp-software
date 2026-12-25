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

namespace Tests\Feature\Production;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\ProductUnitSetting;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Production\ProductionException;
use App\Support\Production\ProductionOrderService;
use App\Support\Production\ProductionOutputService;
use App\Support\Sales\SalesOrderService;
use App\Support\Sales\SalesProductionRequirementService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Output receipt + allocation (PLAN Phase 9, M9.1), centred on the excess
 * rule (doc 11.3): 1000 ordered / 1200 good -> 1000 allocated + 200 balance,
 * with the preview identity `good == allocated + balance` always holding.
 */
class ProductionOutputServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Product $cloth;

    private Unit $pc;

    private Godown $main;

    private User $admin;

    private ProductionOrderService $orders;

    private ProductionOutputService $outputs;

    private SalesOrderService $sales;

    private SalesProductionRequirementService $requirements;

    private StockPostingService $stock;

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

        // `cloth` has no BOM: output tests only care about good output.
        $this->cloth = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'CLOTH-1',
            'name' => 'Greige Cloth',
        ]);

        $this->pc = Unit::where('code', 'PC')->firstOrFail();

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->cloth->id,
            'stock_unit_id' => $this->pc->id,
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['company_id' => $this->company->id])->save();
        $this->admin->assignRole('admin');

        $this->orders = app(ProductionOrderService::class);
        $this->outputs = app(ProductionOutputService::class);
        $this->sales = app(SalesOrderService::class);
        $this->requirements = app(SalesProductionRequirementService::class);
        $this->stock = app(StockPostingService::class);
    }

    // -------------------------------------------------- the excess output rule

    public function test_excess_output_allocates_the_claim_first_and_leaves_balance(): void
    {
        // 1000 ordered on the sales line.
        $so = $this->makeConfirmedSalesOrder(1000);
        $order = $this->makeOrderBased(1000, [[$so->id, $so->items[0]->id, 1000]]);
        $this->orders->start($order, $this->admin);

        // 1200 good received -> 1000 allocated + 200 balance (doc 11.3).
        $output = $this->outputs->recordOutput($order, [
            'good_quantity' => 1200,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $this->assertEqualsWithDelta(1200.0, (float) $output->good_quantity, 0.000001);

        $order->refresh();
        $this->assertEqualsWithDelta(1200.0, $order->received_good_quantity, 0.000001);
        $this->assertEqualsWithDelta(1000.0, $order->allocatedQuantity(), 0.000001);
        $this->assertEqualsWithDelta(200.0, $order->balanceQuantity(), 0.000001);

        $link = $order->links()->firstOrFail();
        $this->assertEqualsWithDelta(1000.0, $link->allocated_quantity, 0.000001);
        $this->assertEqualsWithDelta(0.0, $link->remainingQuantity(), 0.000001);

        // Preview identity: output = allocated + balance.
        $preview = $this->outputs->allocationPreview($order);
        $this->assertEqualsWithDelta(1200.0, $preview['good_received'], 0.000001);
        $this->assertEqualsWithDelta(1000.0, $preview['allocated'], 0.000001);
        $this->assertEqualsWithDelta(200.0, $preview['balance'], 0.000001);
        $this->assertEqualsWithDelta(
            $preview['good_received'],
            $preview['allocated'] + $preview['balance'],
            0.000001,
        );

        // All 1200 really landed in the finished-goods godown.
        $this->assertEqualsWithDelta(1200.0, $this->stock->onHand($this->company->id, $this->cloth->id), 0.000001);
        $this->stock->assertInvariants();
    }

    public function test_stock_based_output_goes_straight_to_balance_stock(): void
    {
        $order = $this->makeStockBased(500);
        $this->orders->start($order, $this->admin);

        $this->outputs->recordOutput($order, [
            'good_quantity' => 500,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $order->refresh();

        $this->assertEqualsWithDelta(0.0, $order->allocatedQuantity(), 0.000001);
        $this->assertEqualsWithDelta(500.0, $order->balanceQuantity(), 0.000001);

        $preview = $this->outputs->allocationPreview($order);
        $this->assertSame([], $preview['links']);
        $this->assertEqualsWithDelta(500.0, $preview['balance'], 0.000001);
    }

    public function test_partial_receipts_accumulate_allocations_up_to_the_claim(): void
    {
        $so = $this->makeConfirmedSalesOrder(1000);
        $order = $this->makeOrderBased(1000, [[$so->id, $so->items[0]->id, 1000]]);
        $this->orders->start($order, $this->admin);

        $this->outputs->recordOutput($order, [
            'good_quantity' => 600,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $order->refresh();
        $this->assertEqualsWithDelta(600.0, $order->allocatedQuantity(), 0.000001);
        $this->assertEqualsWithDelta(0.0, $order->balanceQuantity(), 0.000001);

        $this->outputs->recordOutput($order, [
            'good_quantity' => 800,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $order->refresh();

        // Claim of 1000 is now full; the extra 400 stays balance stock.
        $this->assertEqualsWithDelta(1400.0, $order->received_good_quantity, 0.000001);
        $this->assertEqualsWithDelta(1000.0, $order->allocatedQuantity(), 0.000001);
        $this->assertEqualsWithDelta(400.0, $order->balanceQuantity(), 0.000001);

        $preview = $this->outputs->allocationPreview($order);
        $this->assertEqualsWithDelta(
            $preview['good_received'],
            $preview['allocated'] + $preview['balance'],
            0.000001,
        );
    }

    public function test_rejected_rework_and_scrap_are_counted_but_not_stocked(): void
    {
        $order = $this->makeStockBased(200);
        $this->orders->start($order, $this->admin);

        $output = $this->outputs->recordOutput($order, [
            'good_quantity' => 100,
            'rejected_quantity' => 20,
            'rework_quantity' => 10,
            'scrap_quantity' => 5,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $this->assertEqualsWithDelta(135.0, $output->totalQuantity(), 0.000001);

        $order->refresh();
        $this->assertEqualsWithDelta(100.0, $order->received_good_quantity, 0.000001);
        $this->assertEqualsWithDelta(20.0, $order->received_rejected_quantity, 0.000001);
        $this->assertEqualsWithDelta(10.0, $order->received_rework_quantity, 0.000001);
        $this->assertEqualsWithDelta(5.0, $order->received_scrap_quantity, 0.000001);

        // Only good output hit the ledger.
        $this->assertEqualsWithDelta(100.0, $this->stock->onHand($this->company->id, $this->cloth->id), 0.000001);
        $this->stock->assertInvariants();
    }

    // ------------------------------------------------ requirement fulfilment

    public function test_allocation_fulfils_the_bound_sales_requirement(): void
    {
        $so = $this->makeConfirmedSalesOrder(1000);
        $requirement = $this->requirements->recordProductionRequirement($so->items[0], [
            'shortfall_quantity' => 800,
        ], $this->admin);

        $order = $this->makeOrderBased(800, [[$so->id, $so->items[0]->id, 1000]], $requirement->id);
        $this->orders->start($order, $this->admin);

        $this->outputs->recordOutput($order, [
            'good_quantity' => 300,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $requirement->refresh();
        $this->assertEqualsWithDelta(300.0, $requirement->fulfilled_quantity, 0.000001);
        $this->assertSame('linked_to_production', $requirement->status);
        $this->assertEqualsWithDelta(500.0, $requirement->remainingShortfall(), 0.000001);

        $this->outputs->recordOutput($order, [
            'good_quantity' => 500,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $requirement->refresh();
        $this->assertEqualsWithDelta(800.0, $requirement->fulfilled_quantity, 0.000001);
        $this->assertSame('fulfilled', $requirement->status);
        $this->assertEqualsWithDelta(0.0, $requirement->remainingShortfall(), 0.000001);
    }

    // ---------------------------------------------------------------- guards

    public function test_output_guards_status_quantities_and_address(): void
    {
        $draft = $this->makeStockBased(100);

        try {
            $this->outputs->recordOutput($draft, [
                'good_quantity' => 10,
                'godown_id' => $this->main->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: order still draft.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('must be in progress', $e->getMessage());
        }

        $order = $this->makeStockBased(100);
        $this->orders->start($order, $this->admin);

        try {
            $this->outputs->recordOutput($order, ['godown_id' => $this->main->id], $this->admin);
            $this->fail('Expected ProductionException: nothing to record.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('at least one quantity greater than zero', $e->getMessage());
        }

        try {
            $this->outputs->recordOutput($order, [
                'good_quantity' => -5,
                'godown_id' => $this->main->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: negative quantity.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('cannot be negative', $e->getMessage());
        }

        try {
            $this->outputs->recordOutput($order, ['good_quantity' => 10], $this->admin);
            $this->fail('Expected ProductionException: no godown.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('godown is required', $e->getMessage());
        }

        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);
        $foreignGodown = Godown::create(['company_id' => $otherCompany->id, 'code' => 'BW', 'name' => 'Beta Warehouse']);

        try {
            $this->outputs->recordOutput($order, [
                'good_quantity' => 10,
                'godown_id' => $foreignGodown->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: godown of another company.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('does not exist in this company', $e->getMessage());
        }

        // Nothing was written by the failed attempts.
        $this->assertSame(0, $order->outputs()->count());
        $this->assertEqualsWithDelta(0.0, $this->stock->onHand($this->company->id, $this->cloth->id), 0.000001);
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<int, array{0: int, 1: int, 2: float}>  $links  [soId, itemId, qty]
     */
    private function makeOrderBased(float $planned, array $links, ?int $requirementId = null): ProductionOrder
    {
        $data = [
            'company_id' => $this->company->id,
            'product_id' => $this->cloth->id,
            'planned_quantity' => $planned,
            'method' => ProductionOrder::METHOD_ORDER_BASED,
            'links' => array_map(static fn (array $link): array => [
                'sales_order_id' => $link[0],
                'sales_order_item_id' => $link[1],
                'linked_quantity' => $link[2],
            ], $links),
        ];

        if ($requirementId !== null) {
            $data['sales_production_requirement_id'] = $requirementId;
        }

        return $this->orders->create($data, $this->admin);
    }

    private function makeStockBased(float $planned): ProductionOrder
    {
        return $this->orders->create([
            'company_id' => $this->company->id,
            'product_id' => $this->cloth->id,
            'planned_quantity' => $planned,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
        ], $this->admin);
    }

    private function makeConfirmedSalesOrder(int $quantity): SalesOrder
    {
        $so = $this->sales->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [[
                'product_id' => $this->cloth->id,
                'unit_id' => $this->pc->id,
                'ordered_quantity' => $quantity,
            ]],
        ], $this->admin);

        return $this->sales->confirm($so, $this->admin);
    }
}
