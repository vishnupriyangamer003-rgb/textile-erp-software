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
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionOrder;
use App\Models\ProductType;
use App\Models\ProductUnitSetting;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Production\ProductionException;
use App\Support\Production\ProductionMaterialService;
use App\Support\Production\ProductionOrderService;
use App\Support\Production\ProductionOutputService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Material issue / return / consumption (PLAN Phase 9, M9.1), built around
 * the PLAN identity:
 *
 *     issued - returned - wastage == consumed
 *
 * - it holds after a normal flow,
 * - it gates completion (unaccounted material blocks the order),
 * - recording can never push consumption past the issued pool,
 * - and every issue/return writes its matching single-writer ledger row.
 */
class ProductionMaterialServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $cloth;

    private Product $yarn;

    private Unit $pc;

    private Unit $kg;

    private Godown $main;

    private User $admin;

    private ProductionOrderService $orders;

    private ProductionMaterialService $materials;

    private ProductionOutputService $outputs;

    private StockPostingService $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);

        // `cloth` has no BOM, so its material requirements are added by hand
        // and quantities in the identity tests stay exact.
        $this->cloth = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'CLOTH-1',
            'name' => 'Greige Cloth',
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
            'product_id' => $this->cloth->id,
            'stock_unit_id' => $this->pc->id,
        ]);

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'stock_unit_id' => $this->kg->id,
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['company_id' => $this->company->id])->save();
        $this->admin->assignRole('admin');

        $this->orders = app(ProductionOrderService::class);
        $this->materials = app(ProductionMaterialService::class);
        $this->outputs = app(ProductionOutputService::class);
        $this->stock = app(StockPostingService::class);
    }

    // ------------------------------------------------------- the PLAN identity

    public function test_issued_minus_returned_minus_wastage_equals_consumed(): void
    {
        [$order, $requirement, $yarnId] = $this->floorOrder(100);

        // Issue 100 KG, bring 10 back unused, burn 5 as wastage, use 85.
        $this->materials->issue($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 100,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        $this->materials->returnMaterials($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 10,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        $this->materials->recordConsumption($order, [[
            'material_requirement_id' => $requirement->id,
            'consumed_quantity' => 85,
            'wastage_quantity' => 5,
        ]], $this->admin);

        $requirement->refresh();

        $this->assertEqualsWithDelta(100.0, $requirement->issuedTotal(), 0.000001);
        $this->assertEqualsWithDelta(10.0, $requirement->returnedTotal(), 0.000001);
        $this->assertEqualsWithDelta(5.0, $requirement->wastageTotal(), 0.000001);
        $this->assertEqualsWithDelta(85.0, $requirement->consumedTotal(), 0.000001);

        // issued - returned - wastage == consumed
        $this->assertEqualsWithDelta(
            $requirement->consumedTotal(),
            $requirement->issuedTotal() - $requirement->returnedTotal() - $requirement->wastageTotal(),
            0.000001,
        );
        $this->assertTrue($requirement->identityHolds());
        $this->assertEqualsWithDelta(0.0, $requirement->unaccountedQuantity(), 0.000001);

        // Stock side: the single writer's ledger matches the document flow.
        $this->assertEqualsWithDelta(10.0, $this->stock->onHand($this->company->id, $yarnId), 0.000001);
        $this->assertSame([], $this->stock->violations());
        $this->stock->assertInvariants();
    }

    public function test_completion_is_blocked_until_material_is_fully_accounted(): void
    {
        [$order, $requirement] = $this->floorOrder(100);

        $this->materials->issue($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 100,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        $this->materials->returnMaterials($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 10,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        // 80 consumed + 5 wastage booked against a pool of 90 -> 5 unaccounted.
        $this->materials->recordConsumption($order, [[
            'material_requirement_id' => $requirement->id,
            'consumed_quantity' => 80,
            'wastage_quantity' => 5,
        ]], $this->admin);

        $requirement->refresh();
        $this->assertEqualsWithDelta(5.0, $requirement->unaccountedQuantity(), 0.000001);

        $stage = $order->stages()->firstOrFail();
        $this->orders->completeStage($order, $stage, $this->admin);
        $this->outputs->recordOutput($order, [
            'good_quantity' => 100,
            'godown_id' => $this->main->id,
        ], $this->admin);

        try {
            $this->orders->complete($order, $this->admin);
            $this->fail('Expected ProductionException: 5 KG unaccounted.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('accounted for', $e->getMessage());
            $this->assertStringContainsString('YARN-1', $e->getMessage());
        }

        // Book the remaining 5 KG -> identity holds and the order completes.
        $this->materials->recordConsumption($order, [[
            'material_requirement_id' => $requirement->id,
            'consumed_quantity' => 5,
        ]], $this->admin);

        $requirement->refresh();
        $this->assertTrue($requirement->identityHolds());

        $done = $this->orders->complete($order, $this->admin);
        $this->assertSame(ProductionOrder::STATUS_COMPLETED, $done->status);
    }

    // ------------------------------------------------------------- guard rails

    public function test_consumption_cannot_exceed_the_issued_pool(): void
    {
        [$order, $requirement] = $this->floorOrder(100);

        $this->materials->issue($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 100,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        $this->materials->returnMaterials($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 10,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        // Pool is 100 - 10 = 90; 86 + 5 = 91 would break the identity.
        try {
            $this->materials->recordConsumption($order, [[
                'material_requirement_id' => $requirement->id,
                'consumed_quantity' => 86,
                'wastage_quantity' => 5,
            ]], $this->admin);
            $this->fail('Expected ProductionException: pool exceeded.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('only 90 of issued material is left', $e->getMessage());
        }

        try {
            $this->materials->recordConsumption($order, [[
                'material_requirement_id' => $requirement->id,
                'consumed_quantity' => -1,
            ]], $this->admin);
            $this->fail('Expected ProductionException: negative quantity.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('cannot be negative', $e->getMessage());
        }

        try {
            $this->materials->recordConsumption($order, [[
                'material_requirement_id' => $requirement->id,
                'consumed_quantity' => 0,
                'wastage_quantity' => 0,
            ]], $this->admin);
            $this->fail('Expected ProductionException: nothing to record.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('greater than zero', $e->getMessage());
        }
    }

    public function test_returns_cannot_exceed_issues(): void
    {
        [$order, $requirement] = $this->floorOrder(100);

        $this->materials->issue($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 100,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        try {
            $this->materials->returnMaterials($order, [[
                'material_requirement_id' => $requirement->id,
                'quantity' => 101,
                'godown_id' => $this->main->id,
            ]], $this->admin);
            $this->fail('Expected ProductionException: returning more than issued.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('only 100 has been issued', $e->getMessage());
        }
    }

    public function test_issue_requires_in_progress_status_and_valid_stock(): void
    {
        $order = $this->startStockOrder();
        $requirement = $this->addRequirement($order, 100);

        // Draft orders cannot issue.
        $draft = $this->makeStockOrder();

        try {
            $this->materials->issue($draft, [[
                'material_requirement_id' => $this->addRequirement($draft, 10)->id,
                'quantity' => 1,
                'godown_id' => $this->main->id,
            ]], $this->admin);
            $this->fail('Expected ProductionException: order still draft.');
        } catch (ProductionException $e) {
            $this->assertStringContainsString('while it is draft', $e->getMessage());
        }

        // No yarn in stock -> the single writer refuses the outward row.
        try {
            $this->materials->issue($order, [[
                'material_requirement_id' => $requirement->id,
                'quantity' => 100,
                'godown_id' => $this->main->id,
            ]], $this->admin);
            $this->fail('Expected ProductionException: insufficient stock.');
        } catch (ProductionException) {
            $this->assertEqualsWithDelta(0.0, $this->stock->onHand($this->company->id, $this->yarn->id), 0.000001);
        }

        // Cross-company godown refused by the single writer.
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);
        $foreignGodown = Godown::create(['company_id' => $otherCompany->id, 'code' => 'BW', 'name' => 'Beta Warehouse']);

        try {
            $this->materials->issue($order, [[
                'material_requirement_id' => $requirement->id,
                'quantity' => 1,
                'godown_id' => $foreignGodown->id,
            ]], $this->admin);
            $this->fail('Expected ProductionException: godown of another company.');
        } catch (ProductionException) {
            $this->assertEqualsWithDelta(0.0, $this->stock->onHand($this->company->id, $this->yarn->id), 0.000001);
        }
    }

    public function test_issue_and_return_rows_paired_with_ledger_movements(): void
    {
        [$order, $requirement, $yarnId] = $this->floorOrder(100);

        [$issue] = $this->materials->issue($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 60,
            'godown_id' => $this->main->id,
            'notes' => 'Floor pull',
        ]], $this->admin);

        $this->assertNotNull($issue->stock_movement_id);
        $movement = $issue->movement;
        $this->assertSame('outward', $movement->movement_type);
        $this->assertSame($order->order_number, $movement->reference);
        $this->assertEqualsWithDelta(40.0, $this->stock->onHand($this->company->id, $yarnId), 0.000001);

        [$return] = $this->materials->returnMaterials($order, [[
            'material_requirement_id' => $requirement->id,
            'quantity' => 15,
            'godown_id' => $this->main->id,
        ]], $this->admin);

        $this->assertNotNull($return->stock_movement_id);
        $returnMovement = $return->movement;
        $this->assertSame('inward', $returnMovement->movement_type);
        $this->assertSame($order->order_number, $returnMovement->reference);
        $this->assertEqualsWithDelta(55.0, $this->stock->onHand($this->company->id, $yarnId), 0.000001);

        $this->assertSame([], $this->stock->violations());
        $this->stock->assertInvariants();
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Start a stock-based order (no sales links needed) with one manual
     * yarn requirement of `$quantity` KG and 100 KG of yarn in store.
     *
     * @return array{0: ProductionOrder, 1: ProductionMaterialRequirement, 2: int}
     */
    private function floorOrder(float $quantity): array
    {
        $order = $this->startStockOrder();
        $requirement = $this->addRequirement($order, $quantity);

        $this->stock->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'godown_id' => $this->main->id,
            'quantity' => 100,
        ]);

        return [$order, $requirement, $this->yarn->id];
    }

    private function makeStockOrder(): ProductionOrder
    {
        return $this->orders->create([
            'company_id' => $this->company->id,
            'product_id' => $this->cloth->id,
            'planned_quantity' => 100,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
        ], $this->admin);
    }

    private function startStockOrder(): ProductionOrder
    {
        $order = $this->makeStockOrder();

        return $this->orders->start($order, $this->admin);
    }

    private function addRequirement(ProductionOrder $order, float $quantity): ProductionMaterialRequirement
    {
        return $this->orders->addMaterialRequirement($order, [
            'product_id' => $this->yarn->id,
            'quantity' => $quantity,
            'unit_id' => $this->kg->id,
        ], $this->admin);
    }
}
