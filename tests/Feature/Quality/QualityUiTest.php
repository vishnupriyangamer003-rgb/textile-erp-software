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

namespace Tests\Feature\Quality;

use App\Models\Company;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InspectionResult;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityCriterion;
use App\Models\QualityDisposition;
use App\Models\QualityStandard;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Quality\QualityService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Quality screens over HTTP (Milestone 6.3, PLAN Phase 6 / §2.1).
 *
 * Covers the clarity + direct-flow requirements: standards configured by
 * product type / item / receipt, the GRN → inspection → disposition link in
 * both directions, the literal `held = released + reworked + rejected`
 * equation, scoped godown → location release dropdowns, and the verdict /
 * partition rules at sign-off.
 */
class QualityUiTest extends TestCase
{
    use RefreshDatabase;

    private const HELD = 10.0;

    private const ACCEPTED = 40.0;

    private Company $company;

    private Supplier $supplier;

    private Product $product;

    private Godown $main;

    private Godown $dye;

    private Location $rackA1;

    private Location $binB1;

    private Unit $kg;

    private GoodsReceipt $grn;

    private GoodsReceiptItem $line;

    private QualityStandard $standard;

    private QualityCriterion $moisture;

    private QualityCriterion $colour;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->supplier = Supplier::create(['company_id' => $this->company->id, 'code' => 'SUP-1', 'name' => 'Kovai Spinners']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'YRN', 'name' => 'Yarn']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'COM40',
            'name' => 'Combed 40s Yarn',
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->dye = Godown::create(['company_id' => $this->company->id, 'code' => 'DYE', 'name' => 'Dyeing Store']);
        $this->rackA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-01', 'name' => 'Rack A1']);
        $this->binB1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->dye->id, 'code' => 'B-01', 'name' => 'Bin B1']);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();

        $this->postedReceiptLine();

        $this->standard = QualityStandard::create([
            'company_id' => $this->company->id,
            'code' => 'QS-IN-YRN',
            'name' => 'Incoming yarn check',
            'applies_to' => QualityStandard::APPLIES_PRODUCT_TYPE,
            'product_type_id' => $type->id,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'is_active' => true,
        ]);

        $this->moisture = QualityCriterion::create([
            'company_id' => $this->company->id,
            'quality_standard_id' => $this->standard->id,
            'name' => 'Moisture %',
            'data_type' => QualityCriterion::TYPE_DECIMAL,
            'unit_id' => $this->kg->id,
            'min_value' => 0,
            'max_value' => 8.5,
            'is_mandatory' => true,
            'sort_order' => 1,
        ]);

        $this->colour = QualityCriterion::create([
            'company_id' => $this->company->id,
            'quality_standard_id' => $this->standard->id,
            'name' => 'Colour',
            'data_type' => QualityCriterion::TYPE_TEXT,
            'is_mandatory' => true,
            'sort_order' => 2,
        ]);
    }

    /** A posted GRN line: 40 kg accepted and in stock, 10 kg held and NOT. */
    private function postedReceiptLine(): void
    {
        $po = PurchaseOrder::create([
            'company_id' => $this->company->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-07',
        ]);

        PurchaseOrderItem::create([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 50,
            'stock_quantity' => 50,
            'received_quantity' => 50,
            'accepted_quantity' => self::ACCEPTED,
            'held_quantity' => self::HELD,
        ]);

        $this->grn = GoodsReceipt::create([
            'company_id' => $this->company->id,
            'grn_number' => 'GRN-000001',
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-07',
            'status' => GoodsReceipt::STATUS_POSTED,
        ]);

        $this->line = GoodsReceiptItem::create([
            'company_id' => $this->company->id,
            'goods_receipt_id' => $this->grn->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $this->kg->id,
            'stock_unit_id' => $this->kg->id,
            'received_quantity' => 50,
            'accepted_quantity' => self::ACCEPTED,
            'accepted_stock_quantity' => self::ACCEPTED,
            'held_quantity' => self::HELD,
            'quality_status' => GoodsReceiptItem::QUALITY_HOLD,
            'hold_reason' => 'Moisture above limit',
        ]);

        app(StockPostingService::class)->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => self::ACCEPTED,
            'reference' => 'GRN-000001',
            'user_id' => $this->userWithRole('manager')->id,
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $this->company->id])->save();
        $user->assignRole($role);

        return $user;
    }

    /** An inspection already signed off as a hold — what a disposition needs. */
    private function completedHoldInspection(): Inspection
    {
        return Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => app(QualityService::class)->nextInspectionNumber($this->company->id),
            'quality_standard_id' => $this->standard->id,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'goods_receipt_id' => $this->grn->id,
            'goods_receipt_item_id' => $this->line->id,
            'product_id' => $this->product->id,
            'lot_reference' => 'LOT-77',
            'inspected_quantity' => self::HELD,
            'held_quantity' => self::HELD,
            'unit_id' => $this->kg->id,
            'status' => Inspection::STATUS_COMPLETED,
            'result' => Inspection::RESULT_HOLD,
            'inspected_by' => $this->userWithRole('manager')->id,
            'inspected_at' => now(),
            'completed_by' => $this->userWithRole('manager')->id,
            'completed_at' => now(),
        ]);
    }

    // ------------------------------------------------------------ standards

    public function test_a_standard_is_created_with_its_criteria_and_scoped_to_the_chosen_axis(): void
    {
        $manager = $this->userWithRole('manager');
        $typeId = $this->standard->product_type_id;

        $this->actingAs($manager)->get('/quality/standards/create')->assertOk();

        $this->actingAs($manager)->post('/quality/standards', [
            'code' => 'qs-fab',
            'name' => 'Fabric incoming check',
            'applies_to' => 'product_type',
            'product_type_id' => $typeId,
            'inspection_stage' => 'receipt',
            'is_active' => '1',
            'description' => 'GSM and shrinkage',
            'criteria' => [
                ['name' => 'GSM', 'data_type' => 'measurement', 'min_value' => 110, 'max_value' => 130, 'is_mandatory' => '1'],
                ['name' => 'Shrinkage', 'data_type' => 'decimal', 'min_value' => 0, 'max_value' => 3, 'is_mandatory' => ''],
            ],
        ])->assertRedirect();

        $standard = QualityStandard::where('code', 'QS-FAB')->firstOrFail();

        // Code is normalised, the axis column is kept, and no other scope
        // column survives the choice.
        $this->assertSame('product_type', $standard->applies_to);
        $this->assertSame($typeId, $standard->product_type_id);
        $this->assertNull($standard->product_id);
        $this->assertNull($standard->goods_receipt_id);

        $this->assertSame(['GSM', 'Shrinkage'], $standard->criteria()->orderBy('sort_order')->pluck('name')->all());
        $this->assertTrue($standard->criteria()->where('name', 'GSM')->firstOrFail()->is_mandatory);

        $this->actingAs($manager)->get("/quality/standards/{$standard->id}")
            ->assertOk()
            ->assertSee('QS-FAB')
            ->assertSee('GSM')
            ->assertSee('110');
    }

    public function test_the_scope_axis_demands_its_own_target(): void
    {
        $manager = $this->userWithRole('manager');
        $typeId = $this->standard->product_type_id;

        // product_type axis without a type
        $this->actingAs($manager)->post('/quality/standards', [
            'code' => 'QS-NO-TYPE',
            'name' => 'Missing type',
            'applies_to' => 'product_type',
            'inspection_stage' => 'receipt',
            'criteria' => [['name' => 'Colour', 'data_type' => 'text']],
        ])->assertSessionHasErrors('product_type_id');

        // a stale target for a different axis is cleared, not persisted
        $this->actingAs($manager)->post('/quality/standards', [
            'code' => 'QS-ALL',
            'name' => 'Everything',
            'applies_to' => 'all',
            'product_id' => $this->product->id,
            'inspection_stage' => 'receipt',
            'criteria' => [['name' => 'Colour', 'data_type' => 'text']],
        ])->assertRedirect();

        $standard = QualityStandard::where('code', 'QS-ALL')->firstOrFail();
        $this->assertNull($standard->product_id);

        // a band on a non-numeric criterion is refused
        $this->actingAs($manager)->post('/quality/standards', [
            'code' => 'QS-BAND',
            'name' => 'Bad band',
            'applies_to' => 'all',
            'inspection_stage' => 'receipt',
            'criteria' => [['name' => 'Colour', 'data_type' => 'text', 'min_value' => 1, 'max_value' => 5]],
        ])->assertSessionHasErrors('criteria.0.min_value');
    }

    public function test_a_criterion_with_recorded_readings_cannot_be_removed_by_an_edit(): void
    {
        $manager = $this->userWithRole('manager');
        $inspection = $this->completedHoldInspection();

        InspectionResult::create([
            'company_id' => $this->company->id,
            'inspection_id' => $inspection->id,
            'quality_criterion_id' => $this->moisture->id,
            'criterion_name' => $this->moisture->name,
            'data_type' => $this->moisture->data_type,
            'unit_id' => $this->moisture->unit_id,
            'min_value' => $this->moisture->min_value,
            'max_value' => $this->moisture->max_value,
            'is_mandatory' => true,
            'measured_value' => 9.5,
            'is_pass' => false,
        ]);

        $this->actingAs($manager)->put("/quality/standards/{$this->standard->id}", [
            'code' => $this->standard->code,
            'name' => $this->standard->name,
            'applies_to' => 'product_type',
            'product_type_id' => $this->standard->product_type_id,
            'inspection_stage' => 'receipt',
            'is_active' => '1',
            // "Moisture %" deliberately left off the payload
            'criteria' => [
                ['id' => $this->colour->id, 'name' => 'Colour', 'data_type' => 'text', 'is_mandatory' => '1'],
            ],
        ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNotNull($this->moisture->fresh(), 'a criterion with readings must survive the edit');
        $this->assertSame(2, $this->standard->criteria()->count());

        // …but the unreferenced one can be removed, and a rename sticks
        $this->actingAs($manager)->put("/quality/standards/{$this->standard->id}", [
            'code' => $this->standard->code,
            'name' => $this->standard->name,
            'applies_to' => 'product_type',
            'product_type_id' => $this->standard->product_type_id,
            'inspection_stage' => 'receipt',
            'is_active' => '1',
            'criteria' => [
                ['id' => $this->moisture->id, 'name' => 'Moisture %', 'data_type' => 'decimal', 'min_value' => 0, 'max_value' => 8.5, 'is_mandatory' => '1'],
                ['id' => $this->colour->id, 'name' => 'Evenness', 'data_type' => 'text', 'is_mandatory' => '1'],
            ],
        ])->assertRedirect();

        $this->assertSame('Evenness', $this->colour->fresh()->name);
        $this->assertSame(2, $this->standard->criteria()->count());
    }

    // --------------------------------------------------------- inspections

    public function test_an_inspection_is_opened_from_a_receipt_line_and_carries_the_direct_link(): void
    {
        $operator = $this->userWithRole('operator');

        // The "inspect this line" link pre-fills from the GRN line
        $this->actingAs($operator)
            ->get("/quality/inspections/create?goods_receipt_item_id={$this->line->id}")
            ->assertOk()
            ->assertSee('GRN-000001')
            ->assertSee($this->product->name);

        $this->actingAs($operator)->post('/quality/inspections', [
            'goods_receipt_item_id' => $this->line->id,
            'quality_standard_id' => $this->standard->id,
            'inspected_quantity' => 10,
            'unit_id' => $this->kg->id,
            'lot_reference' => '',
        ])->assertRedirect();

        $inspection = Inspection::where('inspection_number', 'INS-000001')->firstOrFail();

        // The line is authoritative: receipt, product and unit come across
        $this->assertSame($this->grn->id, $inspection->goods_receipt_id);
        $this->assertSame($this->product->id, $inspection->product_id);
        $this->assertSame(Inspection::STATUS_DRAFT, $inspection->status);

        $this->actingAs($operator)
            ->get("/quality/inspections/{$inspection->id}")
            ->assertOk()
            ->assertSee('INS-000001')
            ->assertSee('GRN-000001')
            ->assertSee('Moisture %')
            ->assertSee('Colour')
            // an operator cannot sign off
            ->assertSee('quality.approve');

        // …and the receipt page is reachable from the inspection record
        $this->actingAs($operator)->get("/purchase/grns/{$this->grn->id}")->assertOk();
    }

    public function test_readings_are_recorded_and_the_verdict_must_agree_with_them(): void
    {
        $operator = $this->userWithRole('operator');
        $manager = $this->userWithRole('manager');

        $inspection = $this->completedHoldInspection();
        $inspection->forceFill(['status' => Inspection::STATUS_DRAFT, 'result' => Inspection::RESULT_PENDING])->save();

        // Moisture 9.5 sits OUTSIDE the 0…8.5 band; colour is fine
        $this->actingAs($operator)->post("/quality/inspections/{$inspection->id}/results", [
            'results' => [
                ['quality_criterion_id' => $this->moisture->id, 'measured_value' => 9.5],
                ['quality_criterion_id' => $this->colour->id, 'measured_text' => 'Even'],
            ],
        ])->assertRedirect();

        $moistureResult = InspectionResult::where('inspection_id', $inspection->id)
            ->where('quality_criterion_id', $this->moisture->id)
            ->firstOrFail();

        // The band is snapshotted onto the row and the verdict is stored
        $this->assertFalse($moistureResult->is_pass);
        $this->assertSame(8.5, $moistureResult->max_value);
        $this->assertSame('Moisture %', $moistureResult->criterion_name);

        $this->actingAs($manager)->get("/quality/inspections/{$inspection->id}")
            ->assertOk()
            ->assertSee('Fail')
            ->assertSee('Pass');

        // A passing verdict is refused while a criterion failed
        $this->actingAs($manager)->post("/quality/inspections/{$inspection->id}/complete", [
            'result' => 'pass',
            'accepted_quantity' => 10,
            'rejected_quantity' => 0,
            'held_quantity' => 0,
        ])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Unbalanced quantities are refused too
        $this->actingAs($manager)->post("/quality/inspections/{$inspection->id}/complete", [
            'result' => 'hold',
            'accepted_quantity' => 5,
            'rejected_quantity' => 5,
            'held_quantity' => 0,
        ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Inspection::STATUS_DRAFT, $inspection->fresh()->status);

        // A hold that balances signs off — and it needs quality.approve
        $this->actingAs($operator)->post("/quality/inspections/{$inspection->id}/complete", [
            'result' => 'hold',
            'accepted_quantity' => 0,
            'rejected_quantity' => 0,
            'held_quantity' => 10,
        ])->assertForbidden();

        $this->actingAs($manager)->post("/quality/inspections/{$inspection->id}/complete", [
            'result' => 'hold',
            'accepted_quantity' => 0,
            'rejected_quantity' => 0,
            'held_quantity' => 10,
            'defect_summary' => 'Moisture above limit',
        ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $fresh = $inspection->fresh();
        $this->assertSame(Inspection::STATUS_COMPLETED, $fresh->status);
        $this->assertSame(Inspection::RESULT_HOLD, $fresh->result);
        $this->assertSame($manager->id, $fresh->completed_by);
    }

    public function test_an_inspection_may_not_be_completed_twice_or_readings_changed_afterwards(): void
    {
        $operator = $this->userWithRole('operator');
        $inspection = $this->completedHoldInspection();

        $this->actingAs($operator)->post("/quality/inspections/{$inspection->id}/results", [
            'results' => [['quality_criterion_id' => $this->moisture->id, 'measured_value' => 1]],
        ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $manager = $this->userWithRole('manager');

        $this->actingAs($manager)->post("/quality/inspections/{$inspection->id}/complete", [
            'result' => 'hold',
            'accepted_quantity' => 0,
            'rejected_quantity' => 0,
            'held_quantity' => 10,
        ])
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    // ---------------------------------------------------------------- holds

    public function test_the_hold_workbench_shows_the_equation_and_the_scoped_release_address(): void
    {
        $manager = $this->userWithRole('manager');
        $inspection = $this->completedHoldInspection();

        $response = $this->actingAs($manager)->get('/quality/holds')->assertOk();

        $response
            ->assertSee('GRN-000001')
            ->assertSee('held (10)')
            ->assertSee('= released (0)')
            ->assertSee('+ reworked (0)')
            ->assertSee('+ rejected (0)')
            ->assertSee('+ remaining (10)')
            ->assertSee($this->product->name)
            ->assertSee($inspection->inspection_number)
            // both godowns are offered; their bins are grouped under them
            ->assertSee('MAIN')
            ->assertSee('DYE')
            ->assertSee('A-01')
            ->assertSee('B-01');

        // Without a completed inspection the workbench says so instead of
        // offering a disposition that would be refused.
        $inspection->forceFill(['status' => Inspection::STATUS_DRAFT])->save();

        $this->actingAs($manager)->get('/quality/holds')
            ->assertOk()
            ->assertSee('No completed inspection is linked to this lot yet');
    }

    public function test_a_release_from_the_workbench_moves_the_hold_into_stock(): void
    {
        $manager = $this->userWithRole('manager');
        $inspection = $this->completedHoldInspection();
        $stock = app(StockPostingService::class);

        $this->assertSame(self::ACCEPTED, $stock->onHand($this->company->id, $this->product->id));

        // A release with no godown is refused by validation before anything runs
        $this->actingAs($manager)->post("/quality/holds/{$this->line->id}/dispose", [
            'disposition' => 'release',
            'quantity' => 10,
            'reason' => 'Re-inspection passed',
            'inspection_id' => $inspection->id,
        ])
            ->assertRedirect()
            ->assertSessionHasErrors('godown_id');

        $this->assertSame(self::ACCEPTED, $stock->onHand($this->company->id, $this->product->id));

        // A location belonging to ANOTHER godown is refused by the service
        $this->actingAs($manager)->post("/quality/holds/{$this->line->id}/dispose", [
            'disposition' => 'release',
            'quantity' => 10,
            'reason' => 'Re-inspection passed',
            'inspection_id' => $inspection->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->binB1->id,
        ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, QualityDisposition::count());

        // The scoped dropdown's own choice works
        $this->actingAs($manager)->post("/quality/holds/{$this->line->id}/dispose", [
            'disposition' => 'release',
            'quantity' => 6,
            'reason' => 'Re-inspection passed',
            'inspection_id' => $inspection->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ])
            ->assertRedirect('/quality/holds')
            ->assertSessionHas('success');

        $this->assertSame(self::ACCEPTED + 6, $stock->onHand($this->company->id, $this->product->id));

        // …and the equation on the page now reflects it
        $this->actingAs($manager)->get('/quality/holds')
            ->assertOk()
            ->assertSee('held (10)')
            ->assertSee('released (6)')
            ->assertSee('remaining (4)');

        $disposition = QualityDisposition::firstOrFail();
        $this->assertSame(QualityDisposition::DISPOSITION_RELEASE, $disposition->disposition);
        $this->assertNotNull($disposition->stock_movement_id);

        // Spending the rest with rework posts NOTHING to the ledger
        $this->actingAs($manager)->post("/quality/holds/{$this->line->id}/dispose", [
            'disposition' => 'rework',
            'quantity' => 4,
            'reason' => 'Retwist then re-test',
            'inspection_id' => $inspection->id,
        ])->assertRedirect('/quality/holds');

        $movements = StockMovement::query()->where('movement_type', StockMovement::TYPE_INWARD)->count();
        $this->assertSame(2, $movements, 'only the GRN receipt and the one release may be inward');

        // Fully dispositioned holds drop off the workbench entirely
        $this->actingAs($manager)->get('/quality/holds')
            ->assertOk()
            ->assertSee('No holds waiting');

        $stock->assertInvariants();
    }

    public function test_quality_screens_are_isolated_per_company(): void
    {
        $admin = $this->userWithRole('admin');

        $foreign = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $foreignStandard = QualityStandard::create([
            'company_id' => $foreign->id,
            'code' => 'QS-FOREIGN',
            'name' => 'Their standard',
            'applies_to' => QualityStandard::APPLIES_ALL,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'is_active' => true,
        ]);
        $foreignInspection = Inspection::create([
            'company_id' => $foreign->id,
            'inspection_number' => 'INS-FOREIGN',
            'lot_reference' => 'THEIRS',
        ]);
        $foreignLine = GoodsReceiptItem::create([
            'company_id' => $foreign->id,
            'goods_receipt_id' => $this->grn->id,
            'line_no' => 9,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $this->kg->id,
            'received_quantity' => 5,
            'held_quantity' => 5,
        ]);

        $this->actingAs($admin)->get("/quality/standards/{$foreignStandard->id}")->assertForbidden();
        $this->actingAs($admin)->get("/quality/standards/{$foreignStandard->id}/edit")->assertForbidden();
        $this->actingAs($admin)->get("/quality/inspections/{$foreignInspection->id}")->assertForbidden();
        $this->actingAs($admin)->post("/quality/inspections/{$foreignInspection->id}/results", [
            'results' => [['quality_criterion_id' => $this->moisture->id, 'measured_value' => 1]],
        ])->assertForbidden();

        $inspection = $this->completedHoldInspection();
        $this->actingAs($admin)->post("/quality/holds/{$foreignLine->id}/dispose", [
            'disposition' => 'release',
            'quantity' => 5,
            'reason' => 'Not ours',
            'inspection_id' => $inspection->id,
            'godown_id' => $this->main->id,
        ])->assertForbidden();

        $this->assertSame(0, QualityDisposition::count());
    }
}
