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
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionRoute;
use App\Models\ProductionStage;
use App\Models\ProductionStageAssignment;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageRejection;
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
        $board->assertSee('Floor Progress (WIP)');
        $board->assertSee('Floor Progress & Routes');          // live sidebar link (nav goes live in 10.3)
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

        // A locally recorded rejection gives the dispose endpoint a fixture.
        $rejection = $this->wip->reject(
            $order->fresh(),
            $order->stages()->whereKey($stageIds[0])->firstOrFail(),
            1,
            'Foreign probe',
        );

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->post("/wip/orders/{$order->id}/rejections", [
                'stage_id' => $stageIds[0],
                'disposition' => 'reject',
                'quantity' => 1,
                'reason' => 'foreign',
            ])->assertForbidden();

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->post("/wip/orders/{$order->id}/assignments", [
                'stage_id' => $stageIds[0],
                'status' => 'in_progress',
            ])->assertForbidden();

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreign)->post("/wip/rejections/{$rejection->id}/dispose", [
                'action' => 'confirm_scrap',
            ])->assertForbidden();

        // Nothing leaked into the ledger beyond the local probe above.
        $this->assertEqualsWithDelta(49.0, $this->totalGood($order), 0.000001);
        $this->assertSame(0, ProductionStageAssignment::query()->count());
        $this->wip->assertInvariants();
    }

    public function test_rejection_rework_loop_scrap_and_assignment_story_over_http(): void
    {
        $order = $this->startedOrder(50);
        $stages = $order->stages()->orderBy('sort_order')->get();
        $weave = $stages[0];
        $dye = $stages[1];
        $showUrl = "/wip/orders/{$order->id}";

        // The screen carries the quality workbench, the stage-ageing
        // column and the doc §12.4 promise in plain words.
        $show = $this->actingAs($this->admin)->get($showUrl);
        $show->assertOk();
        $show->assertSee('Record a rejection / rework / scrap');
        $show->assertSee('independently from good WIP');
        $show->assertSee('Ageing (days)');
        $show->assertSee('Hand a stage to a team');
        $show->assertSee('Nobody named yet');
        // No rejection rows yet — the history card stays hidden.
        $show->assertDontSee('Rejections on this order');

        // A viewer may read but never record or dispose.
        $this->actingAs($this->viewer)->get($showUrl)
            ->assertOk()
            ->assertDontSee('Record a rejection / rework / scrap');

        // Reason is mandatory: no reason, no rejection.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/rejections", [
            'stage_id' => $weave->id,
            'disposition' => 'reject',
            'quantity' => 5,
        ])->assertSessionHasErrors('reason');

        // reject: 5 leaves good WIP into the rejected bucket (doc §12.4).
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/rejections", [
            'stage_id' => $weave->id,
            'disposition' => 'reject',
            'quantity' => 5,
            'reason' => 'Selvedge damage found at the frame',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $this->assertEqualsWithDelta(45.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);
        $this->assertEqualsWithDelta(5.0, $this->bucketAt($order, $weave->production_stage_id, 'rejected'), 0.000001);

        // rework: 8 into the rework bucket — still NOT good WIP.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/rejections", [
            'stage_id' => $weave->id,
            'disposition' => 'rework',
            'quantity' => 8,
            'reason' => 'Uneven shade',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $this->assertEqualsWithDelta(37.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);
        $this->assertEqualsWithDelta(8.0, $this->bucketAt($order, $weave->production_stage_id, 'rework'), 0.000001);

        // The history card is live now, with the reasons on it.
        $show = $this->actingAs($this->admin)->get($showUrl);
        $show->assertSee('Rejections on this order');
        $show->assertSee('Selvedge damage found at the frame');
        $show->assertSee('Uneven shade');

        // Disposal needs its action; rework needs a target stage.
        $rejectRow = ProductionStageRejection::query()
            ->where('production_order_id', $order->id)
            ->where('disposition', ProductionStageRejection::DISPOSITION_REJECT)
            ->firstOrFail();
        $reworkRow = ProductionStageRejection::query()
            ->where('production_order_id', $order->id)
            ->where('disposition', ProductionStageRejection::DISPOSITION_REWORK)
            ->firstOrFail();

        $this->actingAs($this->admin)->from($showUrl)
            ->post("/wip/rejections/{$reworkRow->id}/dispose", ['action' => 'rework_back'])
            ->assertSessionHasErrors('target_stage_id');

        // A rejected lot has no next step — refused in plain words.
        $this->actingAs($this->admin)->from($showUrl)
            ->post("/wip/rejections/{$rejectRow->id}/dispose", [
                'action' => 'rework_back',
                'target_stage_id' => $dye->id,
            ])
            ->assertRedirect($showUrl)
            ->assertSessionHas('error');
        $this->assertEqualsWithDelta(8.0, $this->bucketAt($order, $weave->production_stage_id, 'rework'), 0.000001);

        // The rework loop: 8 rework at Weaving → good at Dyeing (D4's
        // chosen stage), two linked legs, invariants intact.
        $this->actingAs($this->admin)->from($showUrl)
            ->post("/wip/rejections/{$reworkRow->id}/dispose", [
                'action' => 'rework_back',
                'target_stage_id' => $dye->id,
            ])
            ->assertRedirect($showUrl)
            ->assertSessionHas('success');

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($order, $weave->production_stage_id, 'rework'), 0.000001);
        $this->assertEqualsWithDelta(8.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);
        $this->wip->assertInvariants();

        // Sending it back twice would double-count — refused, nothing written.
        $this->actingAs($this->admin)->from($showUrl)
            ->post("/wip/rejections/{$reworkRow->id}/dispose", [
                'action' => 'rework_back',
                'target_stage_id' => $dye->id,
            ])
            ->assertSessionHas('error');
        $this->assertEqualsWithDelta(8.0, $this->goodAt($order, $dye->production_stage_id), 0.000001);

        // scrap: recorded out of good, then CONFIRMED off the floor.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/rejections", [
            'stage_id' => $weave->id,
            'disposition' => 'scrap',
            'quantity' => 6,
            'reason' => 'Hole in the cloth',
        ])->assertRedirect($showUrl)->assertSessionHas('success');
        $this->assertEqualsWithDelta(31.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);
        $this->assertEqualsWithDelta(6.0, $this->bucketAt($order, $weave->production_stage_id, 'scrap'), 0.000001);

        $scrapRow = ProductionStageRejection::query()
            ->where('production_order_id', $order->id)
            ->where('disposition', ProductionStageRejection::DISPOSITION_SCRAP)
            ->firstOrFail();

        $this->actingAs($this->admin)->from($showUrl)
            ->post("/wip/rejections/{$scrapRow->id}/dispose", ['action' => 'confirm_scrap'])
            ->assertRedirect($showUrl)
            ->assertSessionHas('success');

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($order, $weave->production_stage_id, 'scrap'), 0.000001);
        $this->assertEqualsWithDelta(31.0, $this->goodAt($order, $weave->production_stage_id), 0.000001);
        $this->wip->assertInvariants(); // conservation survives the write-off

        // Assignment: one LIVE row per stage, re-handover updates it.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/assignments", [
            'stage_id' => $weave->id,
            'status' => 'in_progress',
            'department_id' => $this->dyeing->id,
            'assigned_to' => $this->operator->id,
            'notes' => 'Shift B, frame 3',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $this->assertSame(1, ProductionStageAssignment::query()->count());
        $assignment = ProductionStageAssignment::query()->firstOrFail();
        $this->assertSame(ProductionStageAssignment::STATUS_IN_PROGRESS, $assignment->status);
        $this->assertSame($this->operator->id, (int) $assignment->assigned_to);

        // Unknown status and a stage from ANOTHER order are refused.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/assignments", [
            'stage_id' => $weave->id,
            'status' => 'on_fire',
        ])->assertSessionHasErrors('status');

        $otherOrder = $this->startedOrder(10);
        $foreignStageId = $otherOrder->stages()->firstOrFail()->id;
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/assignments", [
            'stage_id' => $foreignStageId,
            'status' => 'pending',
        ])->assertSessionHasErrors('stage_id');
        $this->assertSame(1, ProductionStageAssignment::query()->count());

        // Re-handing the same stage updates the single row.
        $this->actingAs($this->admin)->from($showUrl)->post("{$showUrl}/assignments", [
            'stage_id' => $weave->id,
            'status' => 'completed',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $this->assertSame(1, ProductionStageAssignment::query()->count());
        $this->assertSame(
            ProductionStageAssignment::STATUS_COMPLETED,
            ProductionStageAssignment::query()->firstOrFail()->status,
        );

        $show = $this->actingAs($this->admin)->get($showUrl);
        $show->assertSee('Hand a stage to a team');
        $show->assertSee('completed'); // the live assignment table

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
        return $this->bucketAt($order, $productionStageId, 'good');
    }

    private function bucketAt(ProductionOrder $order, ?int $productionStageId, string $bucket): float
    {
        return round((float) ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->where('production_stage_id', $productionStageId)
            ->sum("{$bucket}_quantity"), 6);
    }

    private function totalGood(ProductionOrder $order): float
    {
        return round((float) ProductionStageBalance::query()
            ->where('production_order_id', $order->id)
            ->sum('good_quantity'), 6);
    }
}
