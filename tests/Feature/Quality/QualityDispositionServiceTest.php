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

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityDisposition;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Quality\QualityException;
use App\Support\Quality\QualityService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Quality-hold disposition workflow (Milestone 6.2, PLAN Phase 6 / doc §7.5).
 *
 * Must hold (PLAN §8 "Quality" row):
 *   - held stock invisible to available qty,
 *   - disposition required to release,
 *   - rework loop doesn't double-count.
 */
class QualityDispositionServiceTest extends TestCase
{
    use RefreshDatabase;

    private const HELD = 10.0;

    private const ACCEPTED = 40.0;

    private Company $company;

    private Product $product;

    private Godown $godown;

    private Location $location;

    private GoodsReceiptItem $line;

    private Inspection $inspection;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);

        $type = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'YRN',
            'name' => 'Yarn',
        ]);

        $this->godown = Godown::create([
            'company_id' => $this->company->id,
            'code' => 'MAIN',
            'name' => 'Main Store',
        ]);

        $this->location = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->godown->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'COM40',
            'name' => 'Combed 40s Yarn',
        ]);

        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');
        $this->actingAs($this->actor);

        $this->line = $this->postedReceiptLine();

        $this->inspection = Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => 'INS-000001',
            'goods_receipt_id' => $this->line->goods_receipt_id,
            'goods_receipt_item_id' => $this->line->id,
            'product_id' => $this->product->id,
            'inspected_quantity' => self::HELD,
            'held_quantity' => self::HELD,
            'unit_id' => Unit::where('code', 'KG')->firstOrFail()->id,
            'status' => Inspection::STATUS_COMPLETED,
            'result' => Inspection::RESULT_HOLD,
            'defect_summary' => 'Moisture above limit',
            'inspected_by' => $this->actor->id,
            'inspected_at' => now(),
            'completed_by' => $this->actor->id,
            'completed_at' => now(),
        ]);
    }

    /**
     * A posted GRN line: 40 kg accepted and already in the ledger, 10 kg held
     * and deliberately NOT in it (Phase 5 isolation).
     */
    private function postedReceiptLine(): GoodsReceiptItem
    {
        $kg = Unit::where('code', 'KG')->firstOrFail();

        $supplier = Supplier::create([
            'company_id' => $this->company->id,
            'code' => 'SUP-01',
            'name' => 'Kovai Spinners',
        ]);

        $po = PurchaseOrder::create([
            'company_id' => $this->company->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-07',
        ]);

        $poItem = PurchaseOrderItem::create([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $kg->id,
            'ordered_quantity' => 50,
            'stock_quantity' => 50,
            'received_quantity' => 50,
            'accepted_quantity' => self::ACCEPTED,
            'held_quantity' => self::HELD,
        ]);

        $grn = GoodsReceipt::create([
            'company_id' => $this->company->id,
            'grn_number' => 'GRN-000001',
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-07',
            'status' => GoodsReceipt::STATUS_POSTED,
        ]);

        $line = GoodsReceiptItem::create([
            'company_id' => $this->company->id,
            'goods_receipt_id' => $grn->id,
            'purchase_order_item_id' => $poItem->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => $kg->id,
            'stock_unit_id' => $kg->id,
            'received_quantity' => 50,
            'accepted_quantity' => self::ACCEPTED,
            'accepted_stock_quantity' => self::ACCEPTED,
            'held_quantity' => self::HELD,
            'quality_status' => GoodsReceiptItem::QUALITY_HOLD,
            'hold_reason' => 'Moisture above limit',
        ]);

        // The accepted half is in stock exactly as Phase 5 posts it; the held
        // half is not — that is the whole point of the hold.
        app(StockPostingService::class)->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'location_id' => $this->location->id,
            'quantity' => self::ACCEPTED,
            'reference' => 'GRN-000001',
            'user_id' => $this->actor->id,
        ]);

        return $line;
    }

    private function service(): QualityService
    {
        return app(QualityService::class);
    }

    private function stock(): StockPostingService
    {
        return app(StockPostingService::class);
    }

    /** @return array<string, mixed> */
    private function releasePayload(float $quantity, array $overrides = []): array
    {
        return array_merge([
            'disposition' => QualityDisposition::DISPOSITION_RELEASE,
            'quantity' => $quantity,
            'reason' => 'Re-inspection passed',
            'inspection_id' => $this->inspection->id,
            'godown_id' => $this->godown->id,
            'location_id' => $this->location->id,
        ], $overrides);
    }

    public function test_held_quantity_is_invisible_to_available_until_it_is_released(): void
    {
        $companyId = $this->company->id;
        $productId = $this->product->id;

        // Only the accepted 40 kg is on the shelf — the 10 kg hold is not stock yet
        $this->assertSame(self::ACCEPTED, $this->stock()->onHand($companyId, $productId));
        $this->assertSame(self::ACCEPTED, $this->stock()->available($companyId, $productId));
        $this->assertSame(self::HELD, $this->service()->remainingHold($this->line->id));

        $disposition = $this->service()->disposition($this->line, $this->releasePayload(self::HELD), $this->actor);

        // Now — and only now — the held quantity is real, available stock
        $this->assertSame(self::ACCEPTED + self::HELD, $this->stock()->onHand($companyId, $productId));
        $this->assertSame(self::ACCEPTED + self::HELD, $this->stock()->available($companyId, $productId));
        $this->assertSame(0.0, $this->service()->remainingHold($this->line->id));

        $this->assertNotNull($disposition->stock_movement_id, 'a release must record which ledger row it became');
        $this->assertSame(
            StockMovement::TYPE_INWARD,
            $disposition->stockMovement->movement_type,
            'releasing held stock is an inward movement, never an edit',
        );

        $this->stock()->assertInvariants();
    }

    public function test_a_disposition_requires_the_inspection_that_decided_the_hold(): void
    {
        $before = StockMovement::query()->count();

        foreach ([
            'release' => QualityDisposition::DISPOSITION_RELEASE,
            'rework' => QualityDisposition::DISPOSITION_REWORK,
            'reject' => QualityDisposition::DISPOSITION_REJECT,
        ] as $label => $type) {
            try {
                $this->service()->disposition($this->line, [
                    'disposition' => $type,
                    'quantity' => 5,
                    'reason' => 'No inspection',
                    'godown_id' => $this->godown->id,
                ], $this->actor);
                $this->fail("{$label} must be refused without an inspection.");
            } catch (QualityException $exception) {
                $this->assertStringContainsString('inspection', $exception->getMessage());
            }
        }

        $this->assertSame($before, StockMovement::query()->count(), 'a refused disposition must write nothing');
        $this->assertSame(0.0, $this->service()->disposedTotal($this->line->id));
    }

    public function test_a_disposition_cannot_exceed_the_remaining_hold(): void
    {
        // One more than is held
        try {
            $this->service()->disposition($this->line, $this->releasePayload(self::HELD + 1), $this->actor);
            $this->fail('Disposing more than the hold must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('only 10 of the 10 held', $exception->getMessage());
        }

        $this->assertSame(0.0, $this->service()->disposedTotal($this->line->id));

        // Spend it all, then try to spend it again
        $this->service()->disposition($this->line, $this->releasePayload(4), $this->actor);
        $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(6),
            ['disposition' => QualityDisposition::DISPOSITION_REJECT, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);

        $this->assertSame(self::HELD, $this->service()->disposedTotal($this->line->id));
        $this->assertSame(0.0, $this->service()->remainingHold($this->line->id));

        $this->expectException(QualityException::class);
        $this->expectExceptionMessage('fully dispositioned');
        $this->service()->disposition($this->line, $this->releasePayload(1), $this->actor);
    }

    public function test_rework_and_reject_post_nothing_to_the_ledger(): void
    {
        $companyId = $this->company->id;
        $productId = $this->product->id;
        $movementsBefore = StockMovement::query()->count();

        $rework = $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(6),
            ['disposition' => QualityDisposition::DISPOSITION_REWORK, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);

        $reject = $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(4),
            ['disposition' => QualityDisposition::DISPOSITION_REJECT, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);

        $this->assertNull($rework->stock_movement_id);
        $this->assertNull($reject->stock_movement_id);

        $this->assertSame($movementsBefore, StockMovement::query()->count(), 'rework and reject must not touch the ledger');
        $this->assertSame(self::ACCEPTED, $this->stock()->onHand($companyId, $productId), 'unreleased hold stays out of stock');
        $this->assertSame(0.0, $this->service()->remainingHold($this->line->id));

        $this->stock()->assertInvariants();
    }

    public function test_a_rework_loop_cannot_double_count_stock(): void
    {
        $companyId = $this->company->id;
        $productId = $this->product->id;

        // 4 kg goes for rework (no stock), 6 kg is released (real stock)
        $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(4),
            ['disposition' => QualityDisposition::DISPOSITION_REWORK, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);

        $this->service()->disposition($this->line, $this->releasePayload(6), $this->actor);

        // The reworked 4 kg comes back and is released a second time — but the
        // hold is already spent, so it can never post a second time.
        $this->assertSame(0.0, $this->service()->remainingHold($this->line->id));

        try {
            $this->service()->disposition($this->line, $this->releasePayload(4), $this->actor);
            $this->fail('Re-releasing reworked quantity must be refused — it is already dispositioned.');
        } catch (QualityException) {
            $this->assertTrue(true);
        }

        $this->assertSame(
            self::ACCEPTED + 6,
            $this->stock()->onHand($companyId, $productId),
            'the ledger must show exactly one release, never a rework loop',
        );
        $this->assertSame(
            2,
            StockMovement::query()->where('movement_type', StockMovement::TYPE_INWARD)->count(),
            'exactly two inward rows: the GRN receipt and the one release',
        );

        $this->stock()->assertInvariants();
    }

    public function test_disposition_totals_reconcile_to_the_held_equation(): void
    {
        $this->assertSame(
            ['held' => 10.0, 'released' => 0.0, 'reworked' => 0.0, 'rejected' => 0.0, 'remaining' => 10.0],
            $this->service()->dispositionTotals($this->line),
        );

        $this->service()->disposition($this->line, $this->releasePayload(5), $this->actor);
        $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(3),
            ['disposition' => QualityDisposition::DISPOSITION_REWORK, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);
        $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(2),
            ['disposition' => QualityDisposition::DISPOSITION_REJECT, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);

        $totals = $this->service()->dispositionTotals($this->line);

        $this->assertSame(5.0, $totals['released']);
        $this->assertSame(3.0, $totals['reworked']);
        $this->assertSame(2.0, $totals['rejected']);
        $this->assertSame(0.0, $totals['remaining']);

        $this->assertSame(
            $totals['held'],
            round($totals['released'] + $totals['reworked'] + $totals['rejected'] + $totals['remaining'], 6),
            'held = released + reworked + rejected + remaining',
        );
    }

    public function test_a_release_needs_a_usable_godown_in_this_company(): void
    {
        $foreignCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);
        $foreignGodown = Godown::create([
            'company_id' => $foreignCompany->id,
            'code' => 'OTHER',
            'name' => 'Their Store',
        ]);

        $before = StockMovement::query()->count();

        // Missing godown
        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['godown_id' => null]), $this->actor);
            $this->fail('A release without a godown must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('godown', $exception->getMessage());
        }

        // Foreign godown
        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['godown_id' => $foreignGodown->id, 'location_id' => null]), $this->actor);
            $this->fail('A release into another company must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('another company', $exception->getMessage());
        }

        // Location that does not belong to the chosen godown
        $otherGodown = Godown::create(['company_id' => $this->company->id, 'code' => 'DYE', 'name' => 'Dye House']);
        $otherLocation = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $otherGodown->id,
            'code' => 'B-01',
            'name' => 'Bin B1',
        ]);

        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['location_id' => $otherLocation->id]), $this->actor);
            $this->fail('A location from another godown must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('chosen godown', $exception->getMessage());
        }

        $this->assertSame($before, StockMovement::query()->count(), 'a refused release must post nothing');
        $this->assertSame(0.0, $this->service()->disposedTotal($this->line->id));
    }

    public function test_an_inspection_from_another_line_or_company_is_refused(): void
    {
        $foreignCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);

        $foreignInspection = Inspection::create([
            'company_id' => $foreignCompany->id,
            'inspection_number' => 'INS-000001',
            'lot_reference' => 'THEIRS',
        ]);

        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['inspection_id' => $foreignInspection->id]), $this->actor);
            $this->fail('A foreign inspection must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('does not exist in this company', $exception->getMessage());
        }

        // A completed inspection explicitly linked to a DIFFERENT line
        $otherLine = GoodsReceiptItem::create([
            'company_id' => $this->company->id,
            'goods_receipt_id' => $this->line->goods_receipt_id,
            'line_no' => 2,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->product->id,
            'unit_id' => Unit::where('code', 'KG')->firstOrFail()->id,
            'received_quantity' => 5,
            'held_quantity' => 5,
        ]);

        $otherInspection = Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => 'INS-000002',
            'goods_receipt_item_id' => $otherLine->id,
            'product_id' => $this->product->id,
            'lot_reference' => 'OTHER-LOT',
            'status' => Inspection::STATUS_COMPLETED,
            'result' => Inspection::RESULT_HOLD,
        ]);

        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['inspection_id' => $otherInspection->id]), $this->actor);
            $this->fail('An inspection for another lot must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('different receipt line', $exception->getMessage());
        }

        // ...and one that is not linked to any lot at all (a stray record may
        // never authorise spending somebody's hold)
        $unlinked = Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => 'INS-000003',
            'lot_reference' => 'NOT-A-LOT',
            'status' => Inspection::STATUS_COMPLETED,
            'result' => Inspection::RESULT_HOLD,
        ]);

        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['inspection_id' => $unlinked->id]), $this->actor);
            $this->fail('An inspection with no lot link must be refused.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('not linked to this lot', $exception->getMessage());
        }

        // A draft inspection cannot authorise anything yet
        $draft = Inspection::create([
            'company_id' => $this->company->id,
            'inspection_number' => 'INS-000004',
            'goods_receipt_item_id' => $this->line->id,
            'product_id' => $this->product->id,
            'status' => Inspection::STATUS_DRAFT,
        ]);

        try {
            $this->service()->disposition($this->line, $this->releasePayload(5, ['inspection_id' => $draft->id]), $this->actor);
            $this->fail('A draft inspection must not authorise a disposition.');
        } catch (QualityException $exception) {
            $this->assertStringContainsString('still a draft', $exception->getMessage());
        }

        $this->assertSame(0.0, $this->service()->disposedTotal($this->line->id));
    }

    public function test_a_disposition_needs_a_reason_and_a_positive_quantity(): void
    {
        foreach ([
            'no reason' => $this->releasePayload(5, ['reason' => '   ']),
            'zero quantity' => $this->releasePayload(0),
            'unknown type' => $this->releasePayload(5, ['disposition' => 'scrapped']),
        ] as $label => $payload) {
            try {
                $this->service()->disposition($this->line, $payload, $this->actor);
                $this->fail("{$label} must be refused.");
            } catch (QualityException) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(0.0, $this->service()->disposedTotal($this->line->id));
        $this->stock()->assertInvariants();
    }

    public function test_dispositions_emit_an_audit_row_attributed_to_the_actor(): void
    {
        $disposition = $this->service()->disposition($this->line, $this->releasePayload(10), $this->actor);

        $this->assertSame(1, AuditLog::forModel($disposition)->count());

        $log = AuditLog::forModel($disposition)->first();
        $this->assertSame($this->actor->id, $log->user_id);
        $this->assertSame('created', $log->action);
        $this->assertSame('release', $log->after['disposition'] ?? null);
    }

    public function test_inventory_invariants_survive_a_full_release_cycle(): void
    {
        $this->service()->disposition($this->line, $this->releasePayload(5), $this->actor);
        $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(3),
            ['disposition' => QualityDisposition::DISPOSITION_REWORK, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);
        $this->service()->disposition($this->line, array_merge(
            $this->releasePayload(2),
            ['disposition' => QualityDisposition::DISPOSITION_REJECT, 'godown_id' => null, 'location_id' => null],
        ), $this->actor);

        $this->stock()->assertInvariants();
        $this->assertSame(self::ACCEPTED + 5, $this->stock()->onHand($this->company->id, $this->product->id));
        $this->assertSame(0.0, $this->service()->remainingHold($this->line->id));
    }

    public function test_a_failed_disposition_rolls_the_release_back_out_of_the_ledger(): void
    {
        // The ledger row is written BEFORE the disposition row, inside one
        // transaction. Force the second write to fail (a branch that does not
        // exist trips the FK) and the first must be rolled back with it —
        // otherwise a release could exist without its disposition, or vice versa.
        try {
            $this->service()->disposition($this->line, $this->releasePayload(10, ['branch_id' => 999999]), $this->actor);
            $this->fail('Expected a failure from the bogus branch foreign key.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertSame(0, QualityDisposition::query()->count(), 'no disposition row may survive');
        $this->assertSame(0.0, $this->service()->disposedTotal($this->line->id), 'a rolled-back release must leave no disposition');
        $this->assertSame(self::HELD, $this->service()->remainingHold($this->line->id));

        // ...and the release's ledger row must be gone too
        $this->assertSame(self::ACCEPTED, $this->stock()->onHand($this->company->id, $this->product->id));
        $this->assertSame(
            1,
            StockMovement::query()->where('movement_type', StockMovement::TYPE_INWARD)->count(),
            'only the original GRN inward row may remain',
        );
        $this->stock()->assertInvariants();
    }
}
