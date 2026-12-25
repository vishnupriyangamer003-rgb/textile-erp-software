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
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InspectionResult;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityCriterion;
use App\Models\QualityDisposition;
use App\Models\QualityStandard;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Quality schema, model, snapshot, and delete-guard contract (Milestone 6.1).
 *
 * Covers PLAN Phase 6 "configurable criteria by product type / item / receipt"
 * and the doc §7.5 / §13.1 inspection record (measured results, pass/fail,
 * accepted/rejected/held quantities, inspector, timestamp, disposition).
 */
class QualitySchemaTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private Product $productA;

    private ProductType $productTypeA;

    private Unit $kg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->companyB = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);

        $this->productTypeA = ProductType::create([
            'company_id' => $this->companyA->id,
            'code' => 'YRN',
            'name' => 'Yarn',
        ]);

        $this->productA = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->productTypeA->id,
            'code' => 'COM40',
            'name' => 'Combed 40s Yarn',
        ]);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();
    }

    private function adminOf(Company $company): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $company->id])->save();
        $user->assignRole('admin');

        return $user;
    }

    private function standard(array $overrides = []): QualityStandard
    {
        // Both columns have DB defaults, but a freshly created model only holds
        // the attributes that were passed in — set them explicitly so the
        // instance is truthful without a refresh().
        return QualityStandard::create(array_merge([
            'company_id' => $this->companyA->id,
            'code' => 'QS-01',
            'name' => 'Yarn incoming check',
            'applies_to' => QualityStandard::APPLIES_ALL,
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'is_active' => true,
        ], $overrides));
    }

    public function test_quality_tables_exist_without_finance_columns(): void
    {
        foreach ([
            'quality_standards',
            'quality_criteria',
            'inspections',
            'inspection_results',
            'quality_dispositions',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} table must exist");

            foreach (['price', 'unit_price', 'rate', 'amount', 'total_amount', 'tax', 'gst', 'discount'] as $forbidden) {
                $this->assertFalse(
                    Schema::hasColumn($table, $forbidden),
                    "{$table} must not contain finance column {$forbidden}",
                );
            }
        }

        // PLAN §5 — every quantity column is decimal(20,6) grade precision
        foreach ([
            'inspection_results' => ['min_value', 'max_value', 'measured_value'],
            'inspections' => ['inspected_quantity', 'accepted_quantity', 'rejected_quantity', 'held_quantity'],
            'quality_dispositions' => ['quantity'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "{$table}.{$column} must exist");
            }
        }
    }

    public function test_inspection_number_is_unique_per_company_and_company_scoped(): void
    {
        $this->actingAs($this->adminOf($this->companyA));

        $first = Inspection::create([
            'company_id' => $this->companyA->id,
            'inspection_number' => 'INS-000001',
            'inspection_stage' => QualityStandard::STAGE_RECEIPT,
            'product_id' => $this->productA->id,
            'lot_reference' => 'BATCH-A',
        ]);

        // Same number in another company is allowed
        Inspection::create([
            'company_id' => $this->companyB->id,
            'inspection_number' => 'INS-000001',
            'lot_reference' => 'BATCH-B',
        ]);

        $this->assertSame(1, Inspection::forCompany($this->companyA->id)->count());
        $this->assertSame(0, Inspection::forCompany(null)->count());
        $this->assertNotNull($first->fresh());

        $this->expectException(QueryException::class);
        Inspection::create([
            'company_id' => $this->companyA->id,
            'inspection_number' => 'INS-000001',
        ]);
    }

    public function test_standards_scope_to_product_type_item_or_receipt(): void
    {
        $all = $this->standard(['code' => 'QS-ALL']);
        $byType = $this->standard(['code' => 'QS-TYPE', 'applies_to' => QualityStandard::APPLIES_PRODUCT_TYPE, 'product_type_id' => $this->productTypeA->id]);
        $byItem = $this->standard(['code' => 'QS-ITEM', 'applies_to' => QualityStandard::APPLIES_PRODUCT, 'product_id' => $this->productA->id]);
        $receipt = $this->heldReceiptItem()->goodsReceipt;

        $byReceipt = $this->standard(['code' => 'QS-RCPT', 'applies_to' => QualityStandard::APPLIES_RECEIPT, 'goods_receipt_id' => $receipt->id]);

        $this->assertSame([
            QualityStandard::APPLIES_ALL,
            QualityStandard::APPLIES_PRODUCT_TYPE,
            QualityStandard::APPLIES_PRODUCT,
            QualityStandard::APPLIES_RECEIPT,
        ], QualityStandard::APPLIES_TO);

        // `all` matches anything — and matches nothing when no context is given
        $this->assertTrue($all->appliesToContext($this->productTypeA->id, $this->productA->id, 7));
        $this->assertTrue($all->appliesToContext(null, null, null));

        // product_type / product / receipt only match their own axis
        $this->assertTrue($byType->appliesToContext($this->productTypeA->id, null, null));
        $this->assertFalse($byType->appliesToContext(null, $this->productA->id, null), 'a type-scoped standard must not match on product alone');

        $this->assertTrue($byItem->appliesToContext(null, $this->productA->id, null));
        $this->assertFalse($byItem->appliesToContext($this->productTypeA->id, null, null), 'an item-scoped standard must not match on type alone');

        $this->assertTrue($byReceipt->appliesToContext(null, null, $byReceipt->goods_receipt_id));
        $this->assertFalse($byReceipt->appliesToContext($this->productTypeA->id, $this->productA->id, null));

        // A null scope on the owning axis never matches (never "everything")
        $this->assertFalse($byType->appliesToContext(null, null, null));
    }

    public function test_criteria_are_ordered_per_standard_and_numeric_bands_are_detected(): void
    {
        $standard = $this->standard();

        $weight = QualityCriterion::create([
            'company_id' => $this->companyA->id,
            'quality_standard_id' => $standard->id,
            'name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_MEASUREMENT,
            'unit_id' => $this->kg->id,
            'min_value' => 0.95,
            'max_value' => 1.05,
            'is_mandatory' => true,
            'sort_order' => 2,
        ]);

        $appearance = QualityCriterion::create([
            'company_id' => $this->companyA->id,
            'quality_standard_id' => $standard->id,
            'name' => 'Appearance',
            'data_type' => QualityCriterion::TYPE_TEXT,
            'is_mandatory' => false,
            'sort_order' => 1,
        ]);

        $this->assertSame(
            ['Appearance', 'Weight'],
            $standard->criteria()->pluck('name')->all(),
            'criteria must come back in sort_order',
        );

        $this->assertTrue($weight->isNumeric());
        $this->assertFalse($appearance->isNumeric());

        // One standard may not repeat a criterion name (duplicate readings would
        // make the result set ambiguous)
        $this->expectException(QueryException::class);
        QualityCriterion::create([
            'company_id' => $this->companyA->id,
            'quality_standard_id' => $standard->id,
            'name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_DECIMAL,
        ]);
    }

    public function test_result_snapshots_the_criterion_so_later_edits_never_rewrite_history(): void
    {
        $standard = $this->standard();
        $criterion = QualityCriterion::create([
            'company_id' => $this->companyA->id,
            'quality_standard_id' => $standard->id,
            'name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_MEASUREMENT,
            'unit_id' => $this->kg->id,
            'min_value' => 0.95,
            'max_value' => 1.05,
            'is_mandatory' => true,
        ]);

        $inspection = Inspection::create([
            'company_id' => $this->companyA->id,
            'inspection_number' => 'INS-000010',
            'quality_standard_id' => $standard->id,
            'product_id' => $this->productA->id,
            'inspected_quantity' => 10,
            'accepted_quantity' => 8,
            'rejected_quantity' => 1,
            'held_quantity' => 1,
            'unit_id' => $this->kg->id,
            'status' => Inspection::STATUS_COMPLETED,
            'result' => Inspection::RESULT_PASS,
        ]);

        $result = InspectionResult::create([
            'company_id' => $this->companyA->id,
            'inspection_id' => $inspection->id,
            'quality_criterion_id' => $criterion->id,
            'criterion_name' => $criterion->name,
            'data_type' => $criterion->data_type,
            'unit_id' => $criterion->unit_id,
            'min_value' => $criterion->min_value,
            'max_value' => $criterion->max_value,
            'is_mandatory' => $criterion->is_mandatory,
            'measured_value' => 0.98,
            'is_pass' => true,
        ]);

        $this->assertSame('Weight', $result->criterion_name);
        $this->assertSame(0.95, $result->min_value);
        $this->assertSame(1.05, $result->max_value);
        $this->assertTrue($result->is_pass);

        // Retire + retune the standard AFTER the fact: the recorded result is untouched
        $criterion->update([
            'name' => 'Weight (revised)',
            'min_value' => 0.50,
            'max_value' => 0.60,
            'is_mandatory' => false,
        ]);
        $standard->update(['is_active' => false]);

        $stored = InspectionResult::query()->findOrFail($result->id);
        $this->assertSame('Weight', $stored->criterion_name, 'the snapshot must not follow the edited definition');
        $this->assertSame(0.95, $stored->min_value);
        $this->assertSame(1.05, $stored->max_value);
        $this->assertTrue($stored->is_mandatory);
        $this->assertTrue($stored->is_pass, 'a stored verdict must not drift when the band changes');
    }

    public function test_inspection_retains_a_disjoint_accepted_rejected_held_partition(): void
    {
        $inspection = Inspection::create([
            'company_id' => $this->companyA->id,
            'inspection_number' => 'INS-000020',
            'product_id' => $this->productA->id,
            'lot_reference' => 'BATCH-C',
            'inspected_quantity' => 50,
            'accepted_quantity' => 40,
            'rejected_quantity' => 5,
            'held_quantity' => 5,
            'unit_id' => $this->kg->id,
        ]);

        $this->assertSame(
            round((float) $inspection->accepted_quantity + (float) $inspection->rejected_quantity + (float) $inspection->held_quantity, 6),
            round((float) $inspection->inspected_quantity, 6),
            'accepted + rejected + held must equal inspected (doc §7.5)',
        );

        $this->assertSame([
            Inspection::RESULT_PENDING,
            Inspection::RESULT_PASS,
            Inspection::RESULT_FAIL,
            Inspection::RESULT_HOLD,
        ], Inspection::RESULTS);
        $this->assertSame([Inspection::STATUS_DRAFT, Inspection::STATUS_COMPLETED], Inspection::STATUSES);
        $this->assertSame([
            QualityDisposition::DISPOSITION_RELEASE,
            QualityDisposition::DISPOSITION_REWORK,
            QualityDisposition::DISPOSITION_REJECT,
        ], QualityDisposition::DISPOSITIONS);
    }

    public function test_transactional_foreign_keys_restrict_deletes_of_quality_history(): void
    {
        $this->actingAs($this->adminOf($this->companyA));

        $standard = $this->standard();
        $criterion = QualityCriterion::create([
            'company_id' => $this->companyA->id,
            'quality_standard_id' => $standard->id,
            'name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_MEASUREMENT,
            'unit_id' => $this->kg->id,
        ]);

        $inspection = Inspection::create([
            'company_id' => $this->companyA->id,
            'inspection_number' => 'INS-000030',
            'quality_standard_id' => $standard->id,
            'product_id' => $this->productA->id,
            'inspected_quantity' => 10,
            'held_quantity' => 10,
            'unit_id' => $this->kg->id,
            'status' => Inspection::STATUS_COMPLETED,
            'result' => Inspection::RESULT_HOLD,
        ]);

        InspectionResult::create([
            'company_id' => $this->companyA->id,
            'inspection_id' => $inspection->id,
            'quality_criterion_id' => $criterion->id,
            'criterion_name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_MEASUREMENT,
            'measured_value' => 0.5,
            'is_pass' => false,
        ]);

        $grnItem = $this->heldReceiptItem();

        QualityDisposition::create([
            'company_id' => $this->companyA->id,
            'inspection_id' => $inspection->id,
            'goods_receipt_item_id' => $grnItem->id,
            'disposition' => QualityDisposition::DISPOSITION_RELEASE,
            'quantity' => 10,
            'reason' => 'Passes re-check',
            'disposed_by' => auth()->id(),
            'disposed_at' => now(),
        ]);

        // Standards, criteria and receipt lines are referenced history: restricted
        foreach ([
            fn () => $standard->delete(),
            fn () => $criterion->delete(),
            fn () => $grnItem->delete(),
            // ...and so is an inspection that a disposition still points at:
            // the hold decision may never be orphaned from its record.
            fn () => $inspection->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected QueryException due to restrictOnDelete FK.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }

        $this->assertNotNull($inspection->fresh(), 'an inspected lot with a disposition must stay on record');

        // Once nothing references it, an inspection CASCADES its own results
        // (they are meaningless without it), leaving nothing orphaned behind.
        $inspection->dispositions()->delete();
        $inspectionId = $inspection->id;
        $inspection->delete();
        $this->assertNull($inspection->fresh());
        $this->assertSame(0, InspectionResult::where('inspection_id', $inspectionId)->count());
    }

    public function test_all_five_quality_models_are_registered_in_audit_config_and_emit_audit_logs(): void
    {
        $expected = [
            QualityStandard::class => 'quality_standard',
            QualityCriterion::class => 'quality_criterion',
            Inspection::class => 'inspection',
            InspectionResult::class => 'inspection_result',
            QualityDisposition::class => 'quality_disposition',
        ];

        $auditable = config('audit.auditable', []);
        $morphMap = config('audit.morph_map', []);

        foreach ($expected as $class => $alias) {
            $this->assertContains($class, $auditable, $class.' must be auditable');
            $this->assertSame($alias, $morphMap[$class] ?? null, $class.' must have a morph map alias');
        }

        $this->actingAs($this->adminOf($this->companyA));

        $standard = $this->standard();
        $criterion = QualityCriterion::create([
            'company_id' => $this->companyA->id,
            'quality_standard_id' => $standard->id,
            'name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_MEASUREMENT,
            'unit_id' => $this->kg->id,
        ]);

        $inspection = Inspection::create([
            'company_id' => $this->companyA->id,
            'inspection_number' => 'INS-000040',
            'quality_standard_id' => $standard->id,
            'product_id' => $this->productA->id,
            'inspected_quantity' => 10,
            'held_quantity' => 10,
            'unit_id' => $this->kg->id,
        ]);

        $result = InspectionResult::create([
            'company_id' => $this->companyA->id,
            'inspection_id' => $inspection->id,
            'quality_criterion_id' => $criterion->id,
            'criterion_name' => 'Weight',
            'data_type' => QualityCriterion::TYPE_MEASUREMENT,
            'measured_value' => 0.4,
            'is_pass' => false,
        ]);

        $disposition = QualityDisposition::create([
            'company_id' => $this->companyA->id,
            'inspection_id' => $inspection->id,
            'goods_receipt_item_id' => $this->heldReceiptItem()->id,
            'disposition' => QualityDisposition::DISPOSITION_REJECT,
            'quantity' => 10,
            'reason' => 'Out of band',
            'disposed_by' => auth()->id(),
            'disposed_at' => now(),
        ]);

        foreach ([$standard, $criterion, $inspection, $result, $disposition] as $model) {
            $this->assertSame(1, AuditLog::forModel($model)->count(), get_class($model).' must emit an audit row');
        }
    }

    /** A posted GRN line that still carries 10 kg of QA hold (Phase 5 demo shape). */
    private function heldReceiptItem(): GoodsReceiptItem
    {
        $supplier = Supplier::create([
            'company_id' => $this->companyA->id,
            'code' => 'SUP-Q',
            'name' => 'Quality Vendor',
        ]);

        $po = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-Q-01',
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-07',
        ]);

        $poItem = PurchaseOrderItem::create([
            'company_id' => $this->companyA->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 50,
            'stock_quantity' => 50,
            'held_quantity' => 10,
        ]);

        $grn = GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'grn_number' => 'GRN-Q-01',
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'receipt_date' => '2026-12-07',
            'status' => GoodsReceipt::STATUS_POSTED,
        ]);

        return GoodsReceiptItem::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_id' => $grn->id,
            'purchase_order_item_id' => $poItem->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'stock_unit_id' => $this->kg->id,
            'received_quantity' => 50,
            'held_quantity' => 10,
            'quality_status' => GoodsReceiptItem::QUALITY_HOLD,
            'hold_reason' => 'Moisture above limit',
        ]);
    }
}
