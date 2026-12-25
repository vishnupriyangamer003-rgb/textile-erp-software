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

namespace Tests\Feature\Wip;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionStage;
use App\Models\ProductionStageEntry;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use App\Support\Production\ProductionOrderService;
use App\Support\Production\ProductionOutputService;
use App\Support\Wip\WipPostingService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * End-to-end WIP through the real lifecycle hooks (PLAN Phase 10, D3–D5):
 * start puts the batch on the floor, stage completion sweeps it forward,
 * output draws it down, complete/cancel clear the floor — all through
 * ProductionOrderService / ProductionOutputService, never by hand.
 */
class WipIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Department $department;

    private Product $product;

    private Unit $unit;

    private ProductionStage $weave;

    private ProductionStage $dye;

    private User $actor;

    private ProductionOrderService $orders;

    private ProductionOutputService $outputs;

    private WipPostingService $wip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);

        $branch = Branch::create([
            'company_id' => $this->company->id,
            'code' => 'MAIN',
            'name' => 'Main Branch',
        ]);

        $this->department = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'code' => 'DYE',
            'name' => 'Dyeing',
        ]);

        $type = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);

        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->unit = Unit::where('code', 'M')->firstOrFail();

        $this->weave = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'WEAV',
            'name' => 'Weaving',
            'sort_order' => 10,
        ]);

        $this->dye = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'DYE',
            'name' => 'Dyeing',
            'sort_order' => 20,
        ]);

        Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);

        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');

        $this->orders = app(ProductionOrderService::class);
        $this->outputs = app(ProductionOutputService::class);
        $this->wip = app(WipPostingService::class);
    }

    public function test_start_puts_the_planned_batch_on_the_floor_at_stage_one(): void
    {
        $order = $this->makeOrder(1000);

        $this->assertSame(0, ProductionStageEntry::query()->where('production_order_id', $order->id)->count());

        $this->orders->start($order->fresh(), $this->actor);

        $entry = ProductionStageEntry::query()
            ->where('production_order_id', $order->id)
            ->firstOrFail();

        $this->assertSame(ProductionStageEntry::TYPE_INWARD, $entry->type);
        $this->assertEqualsWithDelta(1000.0, (float) $entry->quantity, 0.000001);
        $this->assertSame($this->weave->id, $entry->production_stage_id);

        $balances = $this->wip->stageBalances($order->fresh());
        $this->assertCount(1, $balances);
        $this->assertEqualsWithDelta(1000.0, (float) $balances[0]->good_quantity, 0.000001);

        $this->wip->assertInvariants();
    }

    public function test_stage_completion_sweeps_the_remaining_batch_to_the_next_stage(): void
    {
        $order = $this->makeOrder(1000);
        $this->orders->start($order->fresh(), $this->actor);

        $stages = $order->stages()->orderBy('sort_order')->get();

        // 600 leaves stage one early as output; the remaining 400 must
        // follow the stage-completion sweep (D4).
        $this->outputs->recordOutput($order->fresh(), [
            'good_quantity' => 600,
            'godown_id' => $this->godown()->id,
        ], $this->actor);

        $this->orders->completeStage($order->fresh(), $stages[0]->fresh(), $this->actor);

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($this->weave), 0.000001, 'stage one is cleared');
        $this->assertEqualsWithDelta(400.0, $this->bucketAt($this->dye), 0.000001, 'the remainder moved forward');

        $sweep = ProductionStageEntry::query()
            ->where('production_order_id', $order->id)
            ->where('type', ProductionStageEntry::TYPE_TRANSFER)
            ->get();

        $this->assertCount(2, $sweep, 'one move = two legs (I2)');
        $this->wip->assertInvariants();
    }

    public function test_output_draws_wip_down_and_excess_is_topped_up_visibly(): void
    {
        $order = $this->makeOrder(1000);
        $this->orders->start($order->fresh(), $this->actor);

        // doc 11.3: plan 1000, the floor actually produced 1200 good.
        $this->outputs->recordOutput($order->fresh(), [
            'good_quantity' => 1200,
            'godown_id' => $this->godown()->id,
        ], $this->actor);

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($this->weave), 0.000001, 'WIP never goes negative');

        $topUp = ProductionStageEntry::query()
            ->where('production_order_id', $order->id)
            ->where('reason', WipPostingService::EXCESS_REASON)
            ->first();

        $this->assertNotNull($topUp, 'the authorised excess is visible with its reason');
        $this->assertEqualsWithDelta(200.0, (float) $topUp->quantity, 0.000001);

        $this->wip->assertInvariants();
    }

    public function test_completing_the_order_clears_the_floor(): void
    {
        $order = $this->makeOrder(1000);
        $this->orders->start($order->fresh(), $this->actor);

        $stages = $order->stages()->orderBy('sort_order')->get();
        $this->orders->completeStage($order->fresh(), $stages[0]->fresh(), $this->actor);
        $this->orders->completeStage($order->fresh(), $stages[1]->fresh(), $this->actor);

        // 900 of the 1000 is received as output; the remaining 100 never
        // made it and must leave with the order.
        $this->outputs->recordOutput($order->fresh(), [
            'good_quantity' => 900,
            'godown_id' => $this->godown()->id,
        ], $this->actor);

        $this->orders->complete($order->fresh(), $this->actor);

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($this->weave) + $this->bucketAt($this->dye), 0.000001);

        $close = ProductionStageEntry::query()
            ->where('production_order_id', $order->id)
            ->where('reason', 'Order completed')
            ->first();

        $this->assertNotNull($close);
        $this->assertEqualsWithDelta(-100.0, (float) $close->quantity, 0.000001, 'the leftover 100 leaves with a reason');
        $this->wip->assertInvariants();
    }

    public function test_cancelling_a_started_order_takes_the_batch_off_the_floor(): void
    {
        $order = $this->makeOrder(500);
        $this->orders->start($order->fresh(), $this->actor);

        $this->assertEqualsWithDelta(500.0, $this->bucketAt($this->weave), 0.000001);

        $this->orders->cancel($order->fresh(), $this->actor, 'Customer cancelled');

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($this->weave), 0.000001);

        $close = ProductionStageEntry::query()
            ->where('production_order_id', $order->id)
            ->where('reason', 'Order cancelled')
            ->first();

        $this->assertNotNull($close);
        $this->assertEqualsWithDelta(-500.0, (float) $close->quantity, 0.000001);
        $this->wip->assertInvariants();
    }

    public function test_a_draft_order_never_touches_the_floor(): void
    {
        $order = $this->makeOrder(100);

        $this->assertSame(
            0,
            ProductionStageEntry::query()->where('production_order_id', $order->id)->count(),
            'creating an order posts nothing — only start() does (D3)',
        );
    }

    // ---------------------------------------------------------------- helpers

    private function makeOrder(float $planned): ProductionOrder
    {
        return $this->orders->create([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'planned_quantity' => $planned,
            'stock_unit_id' => $this->unit->id,
        ], $this->actor);
    }

    private function bucketAt(ProductionStage $stage, string $bucket = ProductionStageEntry::BUCKET_GOOD): float
    {
        $order = ProductionOrder::query()->orderByDesc('id')->firstOrFail();

        return round((float) ProductionStageEntry::query()
            ->where('production_order_id', $order->id)
            ->where('production_stage_id', $stage->id)
            ->where('bucket', $bucket)
            ->sum('quantity'), 6);
    }

    private function godown(): Godown
    {
        return Godown::query()->where('company_id', $this->company->id)->firstOrFail();
    }
}
