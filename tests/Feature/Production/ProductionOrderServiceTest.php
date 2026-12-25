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

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionStage;
use App\Models\ProductType;
use App\Models\ProductUnitSetting;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use App\Support\Bom\BomService;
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
 * Production order lifecycle (PLAN Phase 9, M9.1): department method
 * policy (doc 11.1), stage snapshot + "completion requires all stages"
 * (doc 11.2), sales link guards, requirement binding across the Phase 8
 * boundary, and cancel semantics.
 */
class ProductionOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Customer $customer;

    private Product $shirt;

    private Product $yarn;

    private Unit $pc;

    private Unit $kg;

    private Godown $main;

    private Department $sewing;

    private User $admin;

    private ProductionOrderService $production;

    private ProductionOutputService $outputs;

    private SalesOrderService $sales;

    private SalesProductionRequirementService $requirements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->branch = Branch::create(['company_id' => $this->company->id, 'code' => 'B1', 'name' => 'Main']);
        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'code' => 'CUS-01',
            'name' => 'Anand Knits',
        ]);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'GAR', 'name' => 'Garment']);

        $this->shirt = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'SHIRT-1',
            'name' => 'Poplin Shirt',
        ]);

        $this->yarn = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'YARN-1',
            'name' => 'Cotton Yarn',
        ]);

        $this->pc = Unit::where('code', 'PC')->firstOrFail();
        $this->kg = Unit::where('code', 'KG')->firstOrFail();

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->shirt->id,
            'stock_unit_id' => $this->pc->id,
        ]);

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'stock_unit_id' => $this->kg->id,
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);

        $this->sewing = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'code' => 'SEW',
            'name' => 'Sewing',
        ]);

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['company_id' => $this->company->id])->save();
        $this->admin->assignRole('admin');

        // Approved BOM: 0.2 KG yarn per 1 PC shirt.
        $bomService = app(BomService::class);
        $header = $bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-SHIRT',
            'name' => 'Shirt BOM',
            'product_id' => $this->shirt->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [[
                'component_product_id' => $this->yarn->id,
                'quantity_mode' => 'fixed',
                'fixed_quantity' => 0.2,
                'unit_id' => $this->kg->id,
            ]],
        ], $this->admin);
        $bomService->approve($header->versions->first(), $this->admin, '2026-01-01');

        $this->production = app(ProductionOrderService::class);
        $this->outputs = app(ProductionOutputService::class);
        $this->sales = app(SalesOrderService::class);
        $this->requirements = app(SalesProductionRequirementService::class);
    }

    // ------------------------------------------------------- creation & stages

    public function test_create_auto_numbers_explodes_bom_and_snapshots_a_default_stage(): void
    {
        $order = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);

        $this->assertSame('MO-000001', $order->order_number);
        $this->assertSame(ProductionOrder::STATUS_DRAFT, $order->status);
        $this->assertNotNull($order->bom_version_id);

        // BOM explosion: 100 PC planned x 0.2 KG = 20 KG yarn requirement.
        $requirement = $order->materialRequirements()->firstOrFail();
        $this->assertSame($this->yarn->id, (int) $requirement->product_id);
        $this->assertEqualsWithDelta(20.0, $requirement->required_quantity, 0.000001);
        $this->assertEqualsWithDelta(20.0, $requirement->required_stock_quantity, 0.000001);
        $this->assertSame('bom', $requirement->source);

        // No configured stages -> one default row so the completion gate is real.
        $stages = $order->stages()->get();
        $this->assertCount(1, $stages);
        $this->assertSame('Production', $stages->first()->name);
        $this->assertSame('pending', $stages->first()->status);
    }

    public function test_configured_stages_are_snapshotted_onto_new_orders(): void
    {
        foreach ([['CUT', 'Cutting', 10], ['SEW', 'Sewing', 20], ['FIN', 'Finishing', 30]] as [$code, $name, $sort]) {
            ProductionStage::create([
                'company_id' => $this->company->id,
                'code' => $code,
                'name' => $name,
                'sort_order' => $sort,
            ]);
        }

        $order = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);

        $this->assertSame(
            ['Cutting', 'Sewing', 'Finishing'],
            $order->stages()->orderBy('sort_order')->pluck('name')->all(),
        );
    }

    // ------------------------------------------- method policy per department

    public function test_department_policy_restricts_methods_and_supplies_the_default(): void
    {
        $finishing = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'code' => 'FIN',
            'name' => 'Finishing',
            'permitted_production_methods' => [ProductionOrder::METHOD_STOCK_BASED],
            'default_production_method' => ProductionOrder::METHOD_STOCK_BASED,
        ]);

        // 1. Restricted department refuses the other method (PLAN test).
        try {
            $this->makeOrder([
                'method' => ProductionOrder::METHOD_ORDER_BASED,
                'department_id' => $finishing->id,
            ]);
            $this->fail('Expected ProductionException: order_based is not permitted by Finishing.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('does not permit', $e->getMessage());
            $this->assertStringContainsString('order_based', $e->getMessage());
        }

        // 2. Omitted method falls back to the department default.
        $order = $this->makeOrder(['department_id' => $finishing->id]);
        $this->assertSame(ProductionOrder::METHOD_STOCK_BASED, $order->method);
        $this->assertSame($finishing->id, (int) $order->department_id);

        // 3. Company level (no department): both methods remain available.
        $orderBased = $this->makeOrder(['method' => ProductionOrder::METHOD_ORDER_BASED]);
        $this->assertSame(ProductionOrder::METHOD_ORDER_BASED, $orderBased->method);

        $stockBased = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);
        $this->assertSame(ProductionOrder::METHOD_STOCK_BASED, $stockBased->method);

        // 4. Unknown method is refused outright.
        try {
            $this->makeOrder(['method' => 'magic_based']);
            $this->fail('Expected ProductionException: unknown method.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('Unknown manufacturing method', $e->getMessage());
        }

        // 5. No method anywhere -> explicit choice required.
        try {
            $this->makeOrder();
            $this->fail('Expected ProductionException: method required.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('Manufacturing method is required', $e->getMessage());
        }
    }

    // ------------------------------------------------------ completion gates

    public function test_completion_requires_every_stage_to_be_completed(): void
    {
        foreach ([['CUT', 'Cutting', 10], ['SEW', 'Sewing', 20], ['FIN', 'Finishing', 30]] as [$code, $name, $sort]) {
            ProductionStage::create([
                'company_id' => $this->company->id,
                'code' => $code,
                'name' => $name,
                'sort_order' => $sort,
            ]);
        }

        $order = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);
        $this->production->start($order, $this->admin);
        $this->outputs->recordOutput($order, [
            'good_quantity' => 50,
            'godown_id' => $this->main->id,
        ], $this->admin);

        $stages = $order->stages()->orderBy('sort_order')->get();
        $this->assertCount(3, $stages);

        // Only the first stage done -> completion refused, naming the rest.
        $this->production->completeStage($order, $stages[0], $this->admin);

        try {
            $this->production->complete($order, $this->admin);
            $this->fail('Expected ProductionException: pending stages remain.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('stage(s) still pending', $e->getMessage());
            $this->assertStringContainsString('Sewing', $e->getMessage());
            $this->assertStringContainsString('Finishing', $e->getMessage());
        }

        $this->production->completeStage($order, $stages[1], $this->admin);
        $this->production->completeStage($order, $stages[2], $this->admin);

        $done = $this->production->complete($order, $this->admin);

        $this->assertSame(ProductionOrder::STATUS_COMPLETED, $done->status);
        $this->assertNotNull($done->completed_at);
        $this->assertSame($this->admin->id, (int) $done->completed_by);
        $this->assertTrue($done->allStagesCompleted());

        // Terminal: nothing can run on a completed order.
        try {
            $this->production->complete($done, $this->admin);
            $this->fail('Expected ProductionException: already completed.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('while it is completed', $e->getMessage());
        }
    }

    // ------------------------------------------------------------- start gate

    public function test_order_based_start_requires_a_linked_sales_line(): void
    {
        $order = $this->makeOrder(['method' => ProductionOrder::METHOD_ORDER_BASED]);

        try {
            $this->production->start($order, $this->admin);
            $this->fail('Expected ProductionException: no sales line linked yet.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('at least one linked sales order line', $e->getMessage());
        }

        $so = $this->makeConfirmedSalesOrder(1000);
        $this->production->linkSalesOrder($order, [
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $so->items[0]->id,
        ], $this->admin);

        $started = $this->production->start($order, $this->admin);

        $this->assertSame(ProductionOrder::STATUS_IN_PROGRESS, $started->status);
        $this->assertNotNull($started->started_at);

        try {
            $this->production->start($started, $this->admin);
            $this->fail('Expected ProductionException: cannot start twice.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('while it is in_progress', $e->getMessage());
        }
    }

    // ------------------------------------------------------------ sales links

    public function test_sales_link_validation_guards(): void
    {
        $so = $this->makeConfirmedSalesOrder(100);
        $item = $so->items[0];
        $order = $this->makeOrder(['method' => ProductionOrder::METHOD_ORDER_BASED]);

        // Draft sales order refused.
        $draftSo = $this->sales->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [[
                'product_id' => $this->shirt->id,
                'unit_id' => $this->pc->id,
                'ordered_quantity' => 50,
            ]],
        ], $this->admin);

        try {
            $this->production->linkSalesOrder($order, [
                'sales_order_id' => $draftSo->id,
                'sales_order_item_id' => $draftSo->items[0]->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: sales order not confirmed.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('must be confirmed', $e->getMessage());
        }

        // Happy path: quantity defaults to the line's unallocated remainder.
        $link = $this->production->linkSalesOrder($order, [
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $item->id,
        ], $this->admin);

        $this->assertEqualsWithDelta(100.0, $link->linked_quantity, 0.000001);
        $this->assertEqualsWithDelta(0.0, $link->allocated_quantity, 0.000001);

        // Duplicate line refused.
        try {
            $this->production->linkSalesOrder($order, [
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $item->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: duplicate link.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('already linked', $e->getMessage());
        }

        // Claim larger than the line's remaining demand refused.
        $order2 = $this->makeOrder(['method' => ProductionOrder::METHOD_ORDER_BASED]);

        try {
            $this->production->linkSalesOrder($order2, [
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $item->id,
                'linked_quantity' => 500,
            ], $this->admin);
            $this->fail('Expected ProductionException: claim exceeds remaining demand.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('only 100 remains unallocated', $e->getMessage());
        }

        // Stock-based orders never link to sales lines.
        $stockOrder = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);

        try {
            $this->production->linkSalesOrder($stockOrder, [
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $item->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: stock-based cannot link.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('only be linked to order-based', $e->getMessage());
        }

        // Product mismatch refused (sales line must match the order's product).
        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'ACC', 'name' => 'Accessory']);
        $other = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'BUTTON-1',
            'name' => 'Button',
        ]);
        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $other->id,
            'stock_unit_id' => $this->pc->id,
        ]);
        $otherSo = $this->sales->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [[
                'product_id' => $other->id,
                'unit_id' => $this->pc->id,
                'ordered_quantity' => 100,
            ]],
        ], $this->admin);
        $otherSo = $this->sales->confirm($otherSo, $this->admin);

        $order3 = $this->makeOrder(['method' => ProductionOrder::METHOD_ORDER_BASED]);

        try {
            $this->production->linkSalesOrder($order3, [
                'sales_order_id' => $otherSo->id,
                'sales_order_item_id' => $otherSo->items[0]->id,
            ], $this->admin);
            $this->fail('Expected ProductionException: product mismatch.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('must match the production order product and variant', $e->getMessage());
        }
    }

    // --------------------------------------------------- requirement binding

    public function test_cancel_releases_a_bound_requirement_back_to_pending(): void
    {
        $so = $this->makeConfirmedSalesOrder(1000);
        $requirement = $this->requirements->recordProductionRequirement($so->items[0], [
            'shortfall_quantity' => 500,
        ], $this->admin);

        $this->assertSame('pending', $requirement->status);

        $order = $this->makeOrder([
            'method' => ProductionOrder::METHOD_ORDER_BASED,
            'sales_production_requirement_id' => $requirement->id,
            'links' => [[
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $so->items[0]->id,
            ]],
        ]);

        $requirement->refresh();
        $this->assertSame('linked_to_production', $requirement->status);
        $this->assertSame($order->id, (int) $requirement->production_order_id);

        // A second order cannot steal an already-linked requirement.
        $otherOrder = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);

        try {
            $this->production->bindRequirement($otherOrder, $requirement->id, $this->admin);
            $this->fail('Expected ProductionException: requirement already linked.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('Only pending production requirements', $e->getMessage());
        }

        // Cancel returns it to pending with the order unlinked.
        $cancelled = $this->production->cancel($order, $this->admin);
        $this->assertSame(ProductionOrder::STATUS_CANCELLED, $cancelled->status);

        $requirement->refresh();
        $this->assertSame('pending', $requirement->status);
        $this->assertNull($requirement->production_order_id);
    }

    public function test_cancel_is_refused_once_output_exists(): void
    {
        $order = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);
        $this->production->start($order, $this->admin);

        $this->outputs->recordOutput($order, [
            'good_quantity' => 10,
            'godown_id' => $this->main->id,
        ], $this->admin);

        try {
            $this->production->cancel($order, $this->admin);
            $this->fail('Expected ProductionException: output already recorded.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('already has output recorded', $e->getMessage());
        }
    }

    // ---------------------------------------------------------- order numbers

    public function test_order_numbers_are_generated_per_company_and_unique(): void
    {
        $custom = $this->makeOrder([
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'order_number' => 'MO-RUSH-1',
        ]);
        $this->assertSame('MO-RUSH-1', $custom->order_number);

        $auto = $this->makeOrder(['method' => ProductionOrder::METHOD_STOCK_BASED]);
        $this->assertSame('MO-000002', $auto->order_number);

        try {
            $this->makeOrder([
                'method' => ProductionOrder::METHOD_STOCK_BASED,
                'order_number' => 'MO-RUSH-1',
            ]);
            $this->fail('Expected ProductionException: duplicate order number.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('already exists in this company', $e->getMessage());
        }
    }

    // ---------------------------------------------------------------- helpers

    /** @param  array<string, mixed>  $overrides */
    private function makeOrder(array $overrides = []): ProductionOrder
    {
        $data = array_merge([
            'company_id' => $this->company->id,
            'product_id' => $this->shirt->id,
            'planned_quantity' => 100,
        ], $overrides);

        return $this->production->create($data, $this->admin);
    }

    private function makeConfirmedSalesOrder(int $quantity): SalesOrder
    {
        $so = $this->sales->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [[
                'product_id' => $this->shirt->id,
                'unit_id' => $this->pc->id,
                'ordered_quantity' => $quantity,
            ]],
        ], $this->admin);

        return $this->sales->confirm($so, $this->admin);
    }
}
