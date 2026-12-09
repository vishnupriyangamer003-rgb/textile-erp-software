<?php

namespace Tests\Feature\Wip;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\ProductionStage;
use App\Models\ProductionStageBalance;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use App\Support\Production\ProductionOrderService;
use App\Support\Wip\WipPostingService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * WIP screens over HTTP (PLAN Phase 10, §10.5 `WipUiTest`).
 *
 * Built with the movement screens (task 10.4) and extended by the
 * rework loop / attach-drop / sidebar story in tasks 10.5–10.6: the
 * three picker families stay separate, refusals flash instead of 500ing,
 * and every posted move reconciles to the ledger (assertInvariants).
 */
class WipUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Department $dyeing;

    private Product $product;

    private Unit $m;

    private Godown $main;

    private Location $rackA1;

    private User $admin;

    private User $viewer;

    private User $operator;

    private ProductionOrderService $orders;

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

        $this->dyeing = Department::create([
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

        $this->m = Unit::where('code', 'M')->firstOrFail();

        ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'WEAV',
            'name' => 'Weaving',
            'sort_order' => 10,
            'department_id' => $this->dyeing->id,
        ]);

        ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'DYE',
            'name' => 'Dyeing',
            'sort_order' => 20,
            'department_id' => $this->dyeing->id,
        ]);

        $this->main = Godown::create([
            'company_id' => $this->company->id,
            'code' => 'MAIN',
            'name' => 'Main Store',
        ]);

        $this->rackA1 = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->main->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        $this->admin = $this->userWithRole('admin');
        $this->viewer = $this->userWithRole('viewer');
        $this->operator = $this->userWithRole('operator');

        $this->orders = app(ProductionOrderService::class);
        $this->wip = app(WipPostingService::class);
    }

    public function test_guest_viewer_and_operator_gates_plus_live_sidebar_link(): void
    {
        $this->get('/wip')->assertRedirect('/login');
        $this->get('/wip/routes')->assertRedirect('/login');

        $order = $this->startedOrder(50);

        // Viewer: read everything, write nothing (wip.view only).
        $board = $this->actingAs($this->viewer)->get('/wip');
        $board->assertOk();
        $board->assertSee('WIP board');
        $board->assertSee('WIP & routes');          // live sidebar link (nav goes live in 10.3)
        $board->assertSee('Where is the unfinished cloth right now?');

        $orderScreen = $this->actingAs($this->viewer)->get("/wip/orders/{$order->id}");
        $orderScreen->assertOk();
        $orderScreen->assertDontSee('Move WIP (partial move)');   // wip.create gated
        $this->actingAs($this->viewer)->get('/wip/routes')->assertOk();

        $this->actingAs($this->viewer)
            ->post("/wip/orders/{$order->id}/transfers", [
                'from_stage_id' => $order->stages()->firstOrFail()->id,
                'to_stage_id' => $order->stages()->orderByDesc('sort_order')->firstOrFail()->id,
                'quantity' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($this->viewer)
            ->post("/wip/orders/{$order->id}/adjustments", [
                'stage_id' => $order->stages()->firstOrFail()->id,
                'bucket' => 'good',
                'delta' => 1,
                'reason' => 'nope',
            ])
            ->assertForbidden();

        // Operator: every wip.* ability (view, create, update).
        $this->actingAs($this->operator)->get('/wip/routes')->assertOk();
        $this->actingAs($this->operator)->get("/wip/orders/{$order->id}")->assertOk();
    }

    public function test_movement_story_over_http_reconciles_to_the_ledger(): void
    {
        $order = $this->startedOrder(50);
        $stages = $order->stages()->orderBy('sort_order')->get();
        $weave = $stages[0];
        $dye = $stages[1];

        // The screen carries the three separate picker families and the
        // live before → change → after preview bar.
        $showUrl = "/wip/orders/{$order->id}";
        $show = $this->actingAs($this->admin)->get($showUrl);
        $show->assertOk();
        $show->assertSee('Move WIP (partial move)');
        $show->assertSee('transfer_preview');
        $show->assertSee("Stage's team (default)", false);   // department select, never merged with stage
        $show->assertSee('entry_godown_id');          // godown select, separate again
        $show->assertSee('entry_location_id');        // location filtered by godown client-side
        $show->assertSee('Put a batch on the floor');
        $show->assertSee('Correct a balance');

        // Partial move: 30 of the 50 at stage one travel to stage two.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/transfers", [
            'from_stage_id' => $weave->id,
            'to_stage_id' => $dye->id,
            'quantity' => 30,
        ])->assertRedirect($showUrl)->assertSessionHas('success');
        $this->assertEqualsWithDelta(20.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);
        $this->assertEqualsWithDelta(30.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);

        // Same position is refused by validation — two different positions
        // are what make a move a move.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/transfers", [
            'from_stage_id' => $weave->id,
            'to_stage_id' => $weave->id,
            'quantity' => 5,
        ])->assertSessionHasErrors('to_stage_id');

        // Over-move: refused atomically, NOTHING written (I1 stays true).
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/transfers", [
            'from_stage_id' => $weave->id,
            'to_stage_id' => $dye->id,
            'quantity' => 999,
        ])->assertSessionHas('error');
        $this->assertEqualsWithDelta(20.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);
        $this->assertEqualsWithDelta(30.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);

        // Manual inward with a godown + location annotation (never a
        // balance key — D1).
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/entries", [
            'type' => 'inward',
            'stage_id' => $weave->id,
            'quantity' => 5,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ])->assertRedirect($showUrl)->assertSessionHas('success');
        $this->assertEqualsWithDelta(25.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);

        // A location from ANOTHER godown is rejected server-side too.
        $otherGodown = Godown::create(['company_id' => $this->company->id, 'code' => 'SEC', 'name' => 'Second Store']);
        $otherBin = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $otherGodown->id,
            'code' => 'B-01',
            'name' => 'Bin B1',
        ]);
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/entries", [
            'type' => 'inward',
            'stage_id' => $weave->id,
            'quantity' => 1,
            'godown_id' => $this->main->id,
            'location_id' => $otherBin->id,
        ])->assertSessionHasErrors('location_id');
        $this->assertEqualsWithDelta(25.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);

        // Return from a previous stage.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/entries", [
            'type' => 'return',
            'stage_id' => $dye->id,
            'quantity' => 2,
        ])->assertRedirect($showUrl);
        $this->assertEqualsWithDelta(32.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);

        // Signed correction with a mandatory reason.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/adjustments", [
            'stage_id' => $dye->id,
            'bucket' => 'good',
            'delta' => -3,
            'reason' => 'Counted short during floor walk',
        ])->assertRedirect($showUrl)->assertSessionHas('success');
        $this->assertEqualsWithDelta(29.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);

        // No reason, no correction; zero delta, no correction.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/adjustments", [
            'stage_id' => $dye->id,
            'bucket' => 'good',
            'delta' => 1,
        ])->assertSessionHasErrors('reason');

        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/adjustments", [
            'stage_id' => $dye->id,
            'bucket' => 'good',
            'delta' => 0,
            'reason' => 'nothing',
        ])->assertSessionHasErrors('delta');
        $this->assertEqualsWithDelta(29.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);

        // The board reads truthfully from the same balances.
        $board = $this->actingAs($this->admin)->get('/wip');
        $board->assertOk();
        $board->assertSee('Weaving');
        $board->assertSee('Dyeing');

        $this->wip->assertInvariants();
    }

    public function test_cross_company_requests_are_refused_on_every_wip_endpoint(): void
    {
        $order = $this->startedOrder(50);
        $stageIds = $order->stages()->pluck('id');

        $route = ProductionRoute::create([
            'company_id' => $this->company->id,
            'code' => 'POP-ROUT',
            'name' => 'Poplin route',
            'applies_to' => ProductionRoute::APPLIES_ALL,
            'is_default' => false,
            'is_active' => true,
        ]);

        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $foreign = $this->userWithRole('admin', $otherCompany);

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->get("/wip/orders/{$order->id}")->assertForbidden();

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->get("/wip/routes/{$route->id}")->assertForbidden();

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->post("/wip/orders/{$order->id}/transfers", [
                'from_stage_id' => $stageIds[0],
                'to_stage_id' => $stageIds[1],
                'quantity' => 1,
            ])->assertForbidden();

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->post("/wip/orders/{$order->id}/entries", [
                'type' => 'inward',
                'stage_id' => $stageIds[0],
                'quantity' => 1,
            ])->assertForbidden();

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->post("/wip/orders/{$order->id}/adjustments", [
                'stage_id' => $stageIds[0],
                'bucket' => 'good',
                'delta' => 1,
                'reason' => 'foreign',
            ])->assertForbidden();

        // Nothing leaked into the ledger.
        $this->assertEqualsWithDelta(50.0, $this->totalGood($order), 0.000001);
        $this->wip->assertInvariants();
    }

    // ----------------------------------------------------------- helpers

    private function userWithRole(string $role, ?Company $company = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => ($company ?? $this->company)->id])->save();
        $user->assignRole($role);

        return $user;
    }

    /** A started order: planned batch already posted at stage one (D3). */
    private function startedOrder(float $planned): ProductionOrder
    {
        $order = $this->orders->create([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'planned_quantity' => $planned,
            'stock_unit_id' => $this->m->id,
        ], $this->admin);

        $this->orders->start($order->fresh(), $this->admin);

        return $order->fresh();
    }

    private function goodAt(ProductionOrder $order, ?int $productionStageId): float
    {
        return round((float) ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->where('production_stage_id', $productionStageId)
            ->sum('good_quantity'), 6);
    }

    private function totalGood(ProductionOrder $order): float
    {
        return round((float) ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->sum('good_quantity'), 6);
    }
}
