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
use App\Models\ProductionOrderStage;
use App\Models\ProductionStage;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageEntry;
use App\Models\ProductionStageRejection;
use App\Models\ProductionStageTransfer;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use App\Support\Wip\WipException;
use App\Support\Wip\WipPostingService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The single WIP writer: ledger + balance atomicity, bucket isolation,
 * paired transfer legs, the D5 excess top-up, the NULL-stage/NULL-department
 * SELECT-then-INSERT gotcha, and invariants I1–I3 (PLAN Phase 10, §10.3).
 */
class WipPostingServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Department $department;

    private Product $product;

    private Unit $unit;

    private ProductionStage $weave;

    private ProductionStage $dye;

    private ProductionOrder $order;

    private ProductionOrderStage $stage1;

    private ProductionOrderStage $stage2;

    private User $actor;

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

        Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);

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

        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');

        $this->order = $this->makeOrder();
        $this->stage1 = $this->makeStage($this->weave, 'Weaving', 10, ProductionOrderStage::STATUS_IN_PROGRESS);
        $this->stage2 = $this->makeStage($this->dye, 'Dyeing', 20, ProductionOrderStage::STATUS_PENDING);

        $this->wip = app(WipPostingService::class);
    }

    // ---------------------------------------------------------------- enter

    public function test_enter_writes_the_ledger_and_the_balance_together(): void
    {
        $entry = $this->wip->enter($this->order, $this->stage1, 100, ['user_id' => $this->actor->id]);

        $this->assertSame(ProductionStageEntry::TYPE_INWARD, $entry->type);
        $this->assertSame(ProductionStageEntry::BUCKET_GOOD, $entry->bucket);
        $this->assertEqualsWithDelta(100.0, (float) $entry->quantity, 0.000001);
        $this->assertSame($this->weave->id, $entry->production_stage_id);
        $this->assertSame($this->order->stock_unit_id, $entry->unit_id);

        $balance = ProductionStageBalance::query()->where('production_order_id', $this->order->id)->firstOrFail();
        $this->assertEqualsWithDelta(100.0, (float) $balance->good_quantity, 0.000001);
        $this->assertNull($balance->department_id);

        $this->assertSame(1, ProductionStageEntry::query()->where('production_order_id', $this->order->id)->count());
        $this->wip->assertInvariants();
    }

    public function test_null_stage_and_null_department_enters_merge_into_one_balance_row(): void
    {
        // An order created before any stage was configured carries the
        // default "Production" row (production_stage_id = NULL, D3), and a
        // stage without a responsible team has department_id = NULL. MySQL
        // treats NULLs as DISTINCT inside a unique index, so `psb_tuple_uniq`
        // alone would allow two rows — the service must merge them itself.
        $defaultStage = $this->makeStage(null, 'Production', 0, ProductionOrderStage::STATUS_IN_PROGRESS);

        $this->wip->enter($this->order, $defaultStage, 100);
        $this->wip->enter($this->order, $defaultStage, 50);

        $this->assertSame(
            1,
            ProductionStageBalance::query()
                ->where('production_order_id', $this->order->id)
                ->whereNull('production_stage_id')
                ->whereNull('department_id')
                ->count(),
            'the NULL/NULL position must be ONE merged row, not two',
        );

        $balance = ProductionStageBalance::query()
            ->where('production_order_id', $this->order->id)
            ->whereNull('production_stage_id')
            ->firstOrFail();

        $this->assertEqualsWithDelta(150.0, (float) $balance->good_quantity, 0.000001);
        $this->wip->assertInvariants();
    }

    // -------------------------------------------------------------- transfer

    public function test_transfer_writes_two_linked_legs_and_moves_both_balances(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        $transfer = $this->wip->transfer($this->order, $this->stage1, $this->stage2, 40, [
            'user_id' => $this->actor->id,
            'reason' => 'Moved to dyeing',
        ]);

        $legs = ProductionStageEntry::query()->where('transfer_id', $transfer->id)->get();

        $this->assertCount(2, $legs, 'exactly two legs (I2)');
        $this->assertSame(40.0, abs((float) $legs->first()->quantity));
        $this->assertEqualsWithDelta(0.0, (float) $legs->sum('quantity'), 0.000001, 'equal magnitude, opposite signs');
        $this->assertTrue(
            $legs->contains(fn (ProductionStageEntry $leg): bool => $leg->quantity > 0)
            && $legs->contains(fn (ProductionStageEntry $leg): bool => $leg->quantity < 0),
        );
        $this->assertSame(ProductionStageEntry::BUCKET_GOOD, $legs->last()->bucket);
        $this->assertTrue((bool) $transfer->is_partial);

        $this->assertEqualsWithDelta(60.0, $this->bucketAt($this->weave), 0.000001);
        $this->assertEqualsWithDelta(40.0, $this->bucketAt($this->dye), 0.000001);

        $this->wip->assertInvariants();
    }

    public function test_transfer_refuses_what_is_not_there_and_writes_nothing(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        try {
            $this->wip->transfer($this->order, $this->stage1, $this->stage2, 500);
            $this->fail('Expected WipException: more than available.');
        } catch (WipException $e) {
            $this->assertStringContainsString('only 100', $e->getMessage());
        }

        $this->assertSame(1, ProductionStageEntry::query()->where('production_order_id', $this->order->id)->count());
        $this->assertSame(0, ProductionStageTransfer::query()->count());
        $this->assertEqualsWithDelta(100.0, $this->bucketAt($this->weave), 0.000001);
        $this->wip->assertInvariants();
    }

    public function test_transfer_refuses_to_move_a_position_onto_itself(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        try {
            $this->wip->transfer($this->order, $this->stage1, $this->stage1, 10);
            $this->fail('Expected WipException: same position.');
        } catch (WipException $e) {
            $this->assertStringContainsString('two different positions', $e->getMessage());
        }

        $this->assertSame(0, ProductionStageTransfer::query()->count());
    }

    // --------------------------------------------------------------- adjust

    public function test_adjust_needs_a_reason_a_non_zero_delta_and_never_goes_negative(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        try {
            $this->wip->adjust($this->order, $this->stage1, ProductionStageEntry::BUCKET_GOOD, 5, '   ');
            $this->fail('Expected WipException: reason required.');
        } catch (WipException $e) {
            $this->assertStringContainsString('needs a reason', $e->getMessage());
        }

        try {
            $this->wip->adjust($this->order, $this->stage1, ProductionStageEntry::BUCKET_GOOD, 0, 'counted twice');
            $this->fail('Expected WipException: zero delta.');
        } catch (WipException $e) {
            $this->assertStringContainsString('change the quantity', $e->getMessage());
        }

        try {
            $this->wip->adjust($this->order, $this->stage1, ProductionStageEntry::BUCKET_GOOD, -500, 'lost roll');
            $this->fail('Expected WipException: would go negative.');
        } catch (WipException $e) {
            $this->assertStringContainsString('negative', $e->getMessage());
        }

        $entry = $this->wip->adjust($this->order, $this->stage1, ProductionStageEntry::BUCKET_GOOD, -10, 'one roll missing');

        $this->assertSame(ProductionStageEntry::TYPE_ADJUST, $entry->type);
        $this->assertEqualsWithDelta(-10.0, (float) $entry->quantity, 0.000001);
        $this->assertEqualsWithDelta(90.0, $this->bucketAt($this->weave), 0.000001);
        $this->wip->assertInvariants();
    }

    // ------------------------------------------------- reject / rework / scrap

    public function test_reject_moves_good_into_the_rejected_bucket_with_a_reason(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        $rejection = $this->wip->reject($this->order, $this->stage1, 10, 'Holes in the cloth');

        $this->assertSame(ProductionStageRejection::DISPOSITION_REJECT, $rejection->disposition);
        $this->assertEqualsWithDelta(10.0, (float) $rejection->quantity, 0.000001);
        $this->assertSame($this->order->stock_unit_id, $rejection->unit_id);

        // Two legs: −good and +rejected, linked to each other, and the
        // rejection row points at the leg that left the good bucket.
        $legs = ProductionStageEntry::query()
            ->where('production_order_id', $this->order->id)
            ->where('type', ProductionStageEntry::TYPE_REJECT)
            ->get();

        $this->assertCount(2, $legs);
        $outbound = $legs->first(fn (ProductionStageEntry $leg): bool => $leg->quantity < 0);
        $this->assertNotNull($outbound);
        $this->assertSame($outbound->id, $rejection->entry_id);
        $this->assertSame($outbound->id, $legs->first(fn (ProductionStageEntry $leg): bool => $leg->quantity > 0)->related_entry_id);

        $balance = ProductionStageBalance::query()->where('production_order_id', $this->order->id)->firstOrFail();
        $this->assertEqualsWithDelta(90.0, (float) $balance->good_quantity, 0.000001);
        $this->assertEqualsWithDelta(10.0, (float) $balance->rejected_quantity, 0.000001);

        $this->wip->assertInvariants();
    }

    public function test_rework_and_scrap_land_in_their_own_buckets_and_need_enough_good(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        $this->wip->rework($this->order, $this->stage1, 15, 'Shade variation');
        $this->wip->scrap($this->order, $this->stage1, 5, 'Torn edge');

        $balance = ProductionStageBalance::query()->where('production_order_id', $this->order->id)->firstOrFail();
        $this->assertEqualsWithDelta(80.0, (float) $balance->good_quantity, 0.000001);
        $this->assertEqualsWithDelta(15.0, (float) $balance->rework_quantity, 0.000001);
        $this->assertEqualsWithDelta(5.0, (float) $balance->scrap_quantity, 0.000001);

        try {
            $this->wip->reject($this->order, $this->stage1, 500, 'Everything is wrong');
            $this->fail('Expected WipException: not enough good WIP.');
        } catch (WipException $e) {
            $this->assertStringContainsString('only 80', $e->getMessage());
        }

        try {
            $this->wip->reject($this->order, $this->stage1, 1, '   ');
            $this->fail('Expected WipException: reason required.');
        } catch (WipException $e) {
            $this->assertStringContainsString('needs a reason', $e->getMessage());
        }

        $this->wip->assertInvariants();
    }

    // ----------------------------------------------------- consume (D5)

    public function test_output_draws_wip_down_and_tops_up_authorised_excess_with_the_reason(): void
    {
        $this->wip->enter($this->order, $this->stage1, 1000);

        // doc 11.3: 1000 planned, 1200 good actually produced.
        $entries = $this->wip->consumeForOutput($this->order, ['good' => 1200]);

        $this->assertEqualsWithDelta(0.0, $this->bucketAt($this->weave), 0.000001, 'WIP may never go negative');

        $topUp = collect($entries)->first(
            fn (ProductionStageEntry $entry): bool => $entry->reason === WipPostingService::EXCESS_REASON,
        );

        $this->assertNotNull($topUp, 'the top-up must be visible on the board with its reason');
        $this->assertSame(ProductionStageEntry::TYPE_INWARD, $topUp->type);
        $this->assertEqualsWithDelta(200.0, (float) $topUp->quantity, 0.000001);

        $this->wip->assertInvariants();
    }

    public function test_output_only_draws_down_buckets_the_floor_actually_recorded(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);
        $this->wip->rework($this->order, $this->stage1, 10, 'Shade variation');

        $this->wip->consumeForOutput($this->order, [
            'good' => 90,
            'rework' => 10,
            'rejected' => 5,   // never recorded on the floor — nothing to draw
            'scrap' => 5,      // ditto
        ]);

        $balance = ProductionStageBalance::query()->where('production_order_id', $this->order->id)->firstOrFail();
        $this->assertEqualsWithDelta(0.0, (float) $balance->good_quantity, 0.000001);
        $this->assertEqualsWithDelta(0.0, (float) $balance->rework_quantity, 0.000001);
        $this->assertEqualsWithDelta(0.0, (float) $balance->rejected_quantity, 0.000001, 'unrecorded rejects are never invented');
        $this->assertEqualsWithDelta(0.0, (float) $balance->scrap_quantity, 0.000001);

        $this->wip->assertInvariants();
    }

    // ------------------------------------------------------ close (complete/cancel)

    public function test_close_on_completion_sweeps_every_bucket_with_the_reason(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);
        $this->wip->reject($this->order, $this->stage1, 10, 'Holes');

        $entries = $this->wip->closeOnCompletion($this->order, 'Order completed');

        $this->assertCount(2, $entries);
        $this->assertSame('Order completed', $entries[0]->reason);
        $this->assertSame(ProductionStageEntry::TYPE_OUTWARD, $entries[0]->type);

        $balance = ProductionStageBalance::query()->where('production_order_id', $this->order->id)->firstOrFail();
        $this->assertTrue($balance->isEmpty(), 'nothing may stay on the floor of a closed order');

        $this->wip->assertInvariants();
    }

    public function test_close_on_completion_is_a_no_op_for_an_order_that_never_started(): void
    {
        $draft = $this->makeOrder(['status' => ProductionOrder::STATUS_DRAFT]);

        $this->assertSame([], $this->wip->closeOnCompletion($draft, 'Order cancelled'));
        $this->assertSame(0, ProductionStageEntry::query()->where('production_order_id', $draft->id)->count());
    }

    // ------------------------------------------------------------- advance

    public function test_advance_sweeps_remaining_good_to_the_next_stage(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        $transfer = $this->wip->advance($this->order, $this->stage1, $this->stage2, [
            'user_id' => $this->actor->id,
            'reason' => 'Stage completed',
        ]);

        $this->assertNotNull($transfer);
        $this->assertEqualsWithDelta(0.0, $this->bucketAt($this->weave), 0.000001);
        $this->assertEqualsWithDelta(100.0, $this->bucketAt($this->dye), 0.000001);
        $this->wip->assertInvariants();
    }

    public function test_advance_is_a_no_op_when_the_order_has_no_wip_rows(): void
    {
        $fresh = $this->makeOrder();

        $this->assertNull($this->wip->advance($fresh, $this->stage1, $this->stage2));
        $this->assertSame(0, ProductionStageEntry::query()->where('production_order_id', $fresh->id)->count());
    }

    // --------------------------------------------------------------- reads

    public function test_reads_report_stage_department_and_ageing(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);
        $this->wip->transfer($this->order, $this->stage1, $this->stage2, 40, [
            'destination_department_id' => $this->department->id,
        ]);

        $balances = $this->wip->stageBalances($this->order);
        $this->assertCount(2, $balances);
        $this->assertSame($this->weave->id, $balances[0]->production_stage_id, 'ordered by stage sequence');
        $this->assertSame($this->dye->id, $balances[1]->production_stage_id);

        $summary = $this->wip->stageSummary($this->order);
        $this->assertSame('Weaving', $summary[0]['name']);
        $this->assertEqualsWithDelta(60.0, $summary[0]['good'], 0.000001);
        $this->assertEqualsWithDelta(40.0, $summary[1]['good'], 0.000001);

        $departments = $this->wip->departmentSummary($this->company->id);
        $this->assertCount(2, $departments);
        $this->assertNull($departments[0]['department_id'], 'biggest bucket first — 60 m with no team beats 40 m with one');
        $this->assertEqualsWithDelta(60.0, $departments[0]['good'], 0.000001);
        $this->assertSame($this->department->id, $departments[1]['department_id']);
        $this->assertEqualsWithDelta(40.0, $departments[1]['good'], 0.000001);
        $this->assertSame($this->order->id, $departments[1]['orders']);

        $this->assertSame(0, $this->wip->ageingDays($this->order), 'posted today');

        // Backdate the ledger WITHOUT the model (the ledger is immutable).
        DB::table('production_stage_entries')
            ->where('production_order_id', $this->order->id)
            ->update(['created_at' => now()->subDays(3)]);

        $this->assertSame(3, $this->wip->ageingDays($this->order));
        $this->assertSame(3, $this->wip->ageingDays($this->order, $this->stage2), 'stage 2 holds 40 m posted 3 days ago');

        // A stage holding nothing reports 0 — nothing is ageing there.
        $this->assertSame(0, $this->wip->ageingDays($this->order, $this->makeStage(null, 'Packing', 30, ProductionOrderStage::STATUS_PENDING)));
    }

    // ----------------------------------------------------------- invariants

    public function test_violations_catch_a_hand_edited_balance(): void
    {
        $this->wip->enter($this->order, $this->stage1, 100);

        $balance = ProductionStageBalance::query()->where('production_order_id', $this->order->id)->firstOrFail();

        // Balances are derived: editing one directly is exactly what I1 forbids.
        $balance->forceFill(['good_quantity' => 999])->save();

        $violations = $this->wip->violations();

        $this->assertNotSame([], $violations);
        $this->assertStringContainsString('≠ ledger', $violations[0]);

        try {
            $this->wip->assertInvariants();
            $this->fail('Expected WipException: invariant breached.');
        } catch (WipException $e) {
            $this->assertStringContainsString('WIP invariant breached', $e->getMessage());
        }
    }

    public function test_ledger_entries_are_immutable_so_history_can_never_be_rewritten(): void
    {
        $entry = $this->wip->enter($this->order, $this->stage1, 100);

        try {
            $entry->update(['quantity' => 1]);
            $this->fail('Expected LogicException: the ledger is append-only.');
        } catch (\LogicException) {
            $this->assertEqualsWithDelta(100.0, $entry->fresh()->quantity, 0.000001);
        }

        try {
            $entry->delete();
            $this->fail('Expected LogicException: the ledger is append-only.');
        } catch (\LogicException) {
            $this->assertSame(1, ProductionStageEntry::query()->where('production_order_id', $this->order->id)->count());
        }
    }

    // ---------------------------------------------------------------- helpers

    private function makeOrder(array $overrides = []): ProductionOrder
    {
        return ProductionOrder::create($overrides + [
            'company_id' => $this->company->id,
            'order_number' => 'MO-'.str_pad((string) (ProductionOrder::max('id') + 1), 6, '0', STR_PAD_LEFT),
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'status' => ProductionOrder::STATUS_IN_PROGRESS,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit->id,
            'planned_quantity' => 100,
        ]);
    }

    private function makeStage(?ProductionStage $stage, string $name, int $sort, string $status): ProductionOrderStage
    {
        return ProductionOrderStage::create([
            'company_id' => $this->company->id,
            'production_order_id' => $this->order->id,
            'production_stage_id' => $stage?->id,
            'name' => $name,
            'sort_order' => $sort,
            'status' => $status,
        ]);
    }

    private function bucketAt(ProductionStage $stage, string $bucket = ProductionStageEntry::BUCKET_GOOD): float
    {
        return round((float) ProductionStageBalance::query()
            ->where('production_order_id', $this->order->id)
            ->where('production_stage_id', $stage->id)
            ->sum("{$bucket}_quantity"), 6);
    }
}
