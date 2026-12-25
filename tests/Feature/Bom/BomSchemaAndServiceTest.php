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

namespace Tests\Feature\Bom;

use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Models\BomVersion;
use App\Models\Company;
use App\Models\FormulaType;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Bom\BomException;
use App\Support\Bom\BomExplosionService;
use App\Support\Bom\BomService;
use App\Support\Formula\FormulaService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BomSchemaAndServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $actor;

    private ProductType $productType;

    private Unit $pc;

    private Unit $m;

    private Unit $kg;

    private BomService $bomService;

    private BomExplosionService $explosionService;

    private FormulaService $formulaService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->actor = User::factory()->create();
        $this->actor->forceFill(['company_id' => $this->company->id])->save();
        $this->actor->assignRole('admin');
        $this->actingAs($this->actor);

        $this->productType = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'GAR',
            'name' => 'Garment',
        ]);

        $this->pc = Unit::where('code', 'PC')->firstOrFail();
        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->kg = Unit::where('code', 'KG')->firstOrFail();

        $this->bomService = app(BomService::class);
        $this->explosionService = app(BomExplosionService::class);
        $this->formulaService = app(FormulaService::class);
    }

    public function test_phase7_tables_exist_without_finance_or_pricing_columns(): void
    {
        $tables = [
            'formula_types',
            'formulas',
            'formula_versions',
            'formula_variables',
            'formula_conditions',
            'formula_tests',
            'formula_calculation_snapshots',
            'bom_headers',
            'bom_versions',
            'bom_items',
            'bom_item_formula_mappings',
            'bom_item_substitutions',
        ];

        $forbiddenFragments = ['price', 'cost', 'rate', 'tax', 'gst', 'discount', 'currency', 'invoice'];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
            $columns = Schema::getColumnListing($table);

            foreach ($columns as $col) {
                foreach ($forbiddenFragments as $fragment) {
                    $this->assertStringNotContainsString(
                        $fragment,
                        strtolower($col),
                        "Forbidden finance column '{$col}' found in {$table}",
                    );
                }
            }
        }

        $this->assertFalse(Schema::hasColumn('formula_calculation_snapshots', 'updated_at'));
    }

    public function test_cycle_detection_catches_self_and_indirect_cycles(): void
    {
        $pA = $this->makeProduct('PRD-A', 'Product A');
        $pB = $this->makeProduct('PRD-B', 'Product B');
        $pC = $this->makeProduct('PRD-C', 'Product C');

        // 1. Self-cycle A -> A
        try {
            $this->bomService->createBom([
                'company_id' => $this->company->id,
                'code' => 'BOM-SELF',
                'name' => 'Self Cycle',
                'product_id' => $pA->id,
                'base_quantity' => 1,
                'yield_unit_id' => $this->pc->id,
                'items' => [
                    [
                        'component_product_id' => $pA->id,
                        'quantity_mode' => BomItem::MODE_FIXED,
                        'fixed_quantity' => 1,
                        'unit_id' => $this->pc->id,
                    ],
                ],
            ], $this->actor);
            $this->fail('Expected BomException for self-cycle A -> A.');
        } catch (BomException $e) {
            $this->assertStringContainsString('Cyclic BOM', $e->getMessage());
        }

        // 2. Indirect 3-node cycle A -> B -> C -> A
        $bomB = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-B',
            'name' => 'BOM B',
            'product_id' => $pB->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [
                [
                    'component_product_id' => $pC->id,
                    'quantity_mode' => BomItem::MODE_FIXED,
                    'fixed_quantity' => 1,
                    'unit_id' => $this->pc->id,
                ],
            ],
        ], $this->actor);
        $this->bomService->approve($bomB->versions->first(), $this->actor, '2026-01-01');

        $bomC = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-C',
            'name' => 'BOM C',
            'product_id' => $pC->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [
                [
                    'component_product_id' => $pA->id,
                    'quantity_mode' => BomItem::MODE_FIXED,
                    'fixed_quantity' => 1,
                    'unit_id' => $this->pc->id,
                ],
            ],
        ], $this->actor);
        $this->bomService->approve($bomC->versions->first(), $this->actor, '2026-01-01');

        $this->expectException(BomException::class);
        $this->expectExceptionMessage('Cyclic BOM');

        $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-A',
            'name' => 'BOM A',
            'product_id' => $pA->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [
                [
                    'component_product_id' => $pB->id,
                    'quantity_mode' => BomItem::MODE_FIXED,
                    'fixed_quantity' => 1,
                    'unit_id' => $this->pc->id,
                ],
            ],
        ], $this->actor);
    }

    public function test_multi_level_explosion_with_formula_mappings_variant_attributes_and_substitutions(): void
    {
        $shirt = $this->makeProduct('SHRT1', 'Classic Shirt');
        $poplin = $this->makeProduct('POP1', 'Cotton Poplin');
        $oxford = $this->makeProduct('OXF1', 'Oxford Shirting');
        $yarn = $this->makeProduct('COM40', '40s Combed Yarn');
        $dye = $this->makeProduct('DYE-BLU', 'Reactive Blue Dye');

        $gsmAttr = ProductAttribute::create([
            'company_id' => $this->company->id,
            'code' => 'GSM',
            'name' => 'GSM',
            'data_type' => 'number',
            'is_active' => true,
        ]);

        ProductAttributeValue::create([
            'company_id' => $this->company->id,
            'product_id' => $poplin->id,
            'product_attribute_id' => $gsmAttr->id,
            'value' => '180',
            'value_num' => 180.0,
        ]);

        // Variant overrides product attribute in combination
        $heavyPoplin = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $poplin->id,
            'sku' => 'POP1-HVY',
            'name' => 'Heavy Poplin',
            'combination' => [
                $gsmAttr->id => ['code' => 'GSM', 'value' => '200'],
            ],
            'combo_hash' => sha1('gsm-200'),
            'is_active' => true,
        ]);

        $ftype = FormulaType::create([
            'company_id' => $this->company->id,
            'code' => 'CONS',
            'name' => 'Consumption',
            'is_active' => true,
        ]);

        $shirtFabFormula = $this->formulaService->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $ftype->id,
            'code' => 'FRM-SHIRT-FAB',
            'name' => 'Shirt Fabric',
            'expression' => 'pieces * 1.8 * 1.05',
            'output_unit_id' => $this->m->id,
            'variables' => [
                ['code' => 'pieces', 'label' => 'Pieces', 'data_type' => 'integer'],
            ],
        ], $this->actor);
        $shirtFabV1 = $this->formulaService->approve($shirtFabFormula->versions->first(), $this->actor, '2026-01-01');

        $dyeFormula = $this->formulaService->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $ftype->id,
            'code' => 'FRM-POP-DYE',
            'name' => 'Poplin Dye',
            'expression' => '((length * width * gsm) / 1000) * (chemical_pct / 100)',
            'output_unit_id' => $this->kg->id,
            'variables' => [
                ['code' => 'length', 'label' => 'Length', 'data_type' => 'decimal', 'unit_id' => $this->m->id],
                ['code' => 'width', 'label' => 'Width', 'data_type' => 'decimal', 'unit_id' => $this->m->id],
                ['code' => 'gsm', 'label' => 'GSM', 'data_type' => 'decimal'],
                ['code' => 'chemical_pct', 'label' => 'Chem %', 'data_type' => 'decimal'],
            ],
        ], $this->actor);
        $dyeV1 = $this->formulaService->approve($dyeFormula->versions->first(), $this->actor, '2026-01-01');

        // Level 2 BOM: POP1 (product-level, base 100 M)
        $popBom = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-POP1',
            'name' => 'Poplin BOM',
            'product_id' => $poplin->id,
            'base_quantity' => 100,
            'yield_unit_id' => $this->m->id,
            'items' => [
                [
                    'sort_order' => 10,
                    'component_product_id' => $yarn->id,
                    'quantity_mode' => BomItem::MODE_FIXED,
                    'fixed_quantity' => 13.5,
                    'unit_id' => $this->kg->id,
                    'wastage_pct' => 2.0,
                ],
                [
                    'sort_order' => 20,
                    'component_product_id' => $dye->id,
                    'quantity_mode' => BomItem::MODE_FORMULA,
                    'formula_id' => $dyeFormula->id,
                    'formula_version_id' => $dyeV1->id,
                    'unit_id' => $this->kg->id,
                    'formula_mappings' => [
                        ['variable_code' => 'length', 'source_type' => BomItemFormulaMapping::SOURCE_PARENT_QTY, 'unit_id' => $this->m->id],
                        ['variable_code' => 'width', 'source_type' => BomItemFormulaMapping::SOURCE_CONSTANT, 'constant_value' => '1.5', 'unit_id' => $this->m->id],
                        ['variable_code' => 'gsm', 'source_type' => BomItemFormulaMapping::SOURCE_PRODUCT_ATTR, 'source_attribute_id' => $gsmAttr->id],
                        ['variable_code' => 'chemical_pct', 'source_type' => BomItemFormulaMapping::SOURCE_CONSTANT, 'constant_value' => '2'],
                    ],
                ],
            ],
        ], $this->actor);
        $this->bomService->approve($popBom->versions->first(), $this->actor, '2026-01-01');

        // Level 1 BOM: SHRT1 (base 1 PC)
        $shirtBom = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-SHRT1',
            'name' => 'Shirt BOM',
            'product_id' => $shirt->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [
                [
                    'sort_order' => 10,
                    'component_product_id' => $poplin->id,
                    'quantity_mode' => BomItem::MODE_FORMULA,
                    'formula_id' => $shirtFabFormula->id,
                    'formula_version_id' => $shirtFabV1->id,
                    'unit_id' => $this->m->id,
                    'formula_mappings' => [
                        ['variable_code' => 'pieces', 'source_type' => BomItemFormulaMapping::SOURCE_PARENT_QTY],
                    ],
                    'substitutions' => [
                        [
                            'substitute_product_id' => $oxford->id,
                            'priority' => 1,
                            'conversion_factor' => 1.05,
                            'unit_id' => $this->m->id,
                        ],
                    ],
                ],
            ],
        ], $this->actor);
        $shirtBomV1 = $this->bomService->approve($shirtBom->versions->first(), $this->actor, '2026-01-01');

        // Explode 1000 PC -> POP1 1890 M -> Yarn 18.9*13.5*1.02=260.253 KG, Dye=10.206 KG
        $result = $this->explosionService->explode(
            version: $shirtBomV1,
            targetQty: 1000,
            asOf: Carbon::parse('2026-05-01'),
            persistSnapshots: true,
            actor: $this->actor,
        );

        $this->assertCount(1, $result->tree);
        $this->assertEqualsWithDelta(1890.0, $result->tree[0]['required_quantity'], 1e-6);
        $this->assertEqualsWithDelta(1984.5, $result->tree[0]['substitutions'][0]['required_quantity'], 1e-6);
        $this->assertCount(2, $result->tree[0]['children']);
        $this->assertCount(2, $result->snapshotIds);

        // Consolidated leaves: COM40 & DYE-BLU
        $leavesByCode = collect($result->consolidatedLeaves)->keyBy('product_code');
        $this->assertEqualsWithDelta(260.253, $leavesByCode['COM40']['required_quantity'], 1e-6);
        $this->assertEqualsWithDelta(10.206, $leavesByCode['DYE-BLU']['required_quantity'], 1e-6);

        // Variant-specific BOM header takes precedence & reads variant combination GSM=200
        $variantBom = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-POP1-HVY',
            'name' => 'Heavy Poplin BOM',
            'product_id' => $poplin->id,
            'product_variant_id' => $heavyPoplin->id,
            'base_quantity' => 100,
            'yield_unit_id' => $this->m->id,
            'items' => [
                [
                    'component_product_id' => $dye->id,
                    'quantity_mode' => BomItem::MODE_FORMULA,
                    'formula_id' => $dyeFormula->id,
                    'unit_id' => $this->kg->id,
                    'formula_mappings' => [
                        ['variable_code' => 'length', 'source_type' => BomItemFormulaMapping::SOURCE_PARENT_QTY, 'unit_id' => $this->m->id],
                        ['variable_code' => 'width', 'source_type' => BomItemFormulaMapping::SOURCE_CONSTANT, 'constant_value' => '1.5', 'unit_id' => $this->m->id],
                        ['variable_code' => 'gsm', 'source_type' => BomItemFormulaMapping::SOURCE_PRODUCT_ATTR, 'source_attribute_id' => $gsmAttr->id],
                        ['variable_code' => 'chemical_pct', 'source_type' => BomItemFormulaMapping::SOURCE_CONSTANT, 'constant_value' => '2'],
                    ],
                ],
            ],
        ], $this->actor);
        $variantBomV1 = $this->bomService->approve($variantBom->versions->first(), $this->actor, '2026-01-01');

        $resolvedVariantBom = $this->bomService->resolveVersionForProduct($this->company->id, $poplin->id, $heavyPoplin->id, Carbon::parse('2026-05-01'));
        $this->assertSame($variantBomV1->id, $resolvedVariantBom->id);

        $varExplosion = $this->explosionService->explode($variantBomV1, 100, asOf: Carbon::parse('2026-05-01'));
        // 100 * 1.5 * 200 / 1000 * 2% = 0.6 KG
        $this->assertEqualsWithDelta(0.6, $varExplosion->tree[0]['required_quantity'], 1e-6);
    }

    public function test_refuses_draft_retired_and_expired_bom_or_pinned_formula_versions(): void
    {
        $shirt = $this->makeProduct('SHRT-G', 'Guard Shirt');
        $dye = $this->makeProduct('DYE-G', 'Guard Dye');

        $ftype = FormulaType::create([
            'company_id' => $this->company->id,
            'code' => 'CONS',
            'name' => 'Consumption',
            'is_active' => true,
        ]);

        $draftFormula = $this->formulaService->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $ftype->id,
            'code' => 'FRM-DRAFT',
            'name' => 'Draft Formula',
            'expression' => 'qty * 0.5',
            'output_unit_id' => $this->kg->id,
            'variables' => [
                ['code' => 'qty', 'label' => 'Qty', 'data_type' => 'decimal'],
            ],
        ], $this->actor);
        $draftFormulaV1 = $draftFormula->versions->first();

        $bom = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-DRAFT-TEST',
            'name' => 'Draft Test BOM',
            'product_id' => $shirt->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [
                [
                    'component_product_id' => $dye->id,
                    'quantity_mode' => BomItem::MODE_FORMULA,
                    'formula_id' => $draftFormula->id,
                    'formula_version_id' => $draftFormulaV1->id,
                    'unit_id' => $this->kg->id,
                    'formula_mappings' => [
                        ['variable_code' => 'qty', 'source_type' => BomItemFormulaMapping::SOURCE_PARENT_QTY],
                    ],
                ],
            ],
        ], $this->actor);
        $draftBomV1 = $bom->versions->first();

        // Cannot explode draft BOM in production mode
        try {
            $this->explosionService->explode($draftBomV1, 10);
            $this->fail('Expected BomException when exploding draft BOM.');
        } catch (BomException) {
            $this->addToAssertionCount(1);
        }

        // Cannot approve BOM referencing a draft pinned formula version
        try {
            $this->bomService->approve($draftBomV1, $this->actor, '2026-01-01');
            $this->fail('Expected BomException when approving BOM with draft pinned formula version.');
        } catch (BomException) {
            $this->addToAssertionCount(1);
        }

        // Approve formula with narrow window, approve BOM, then retire formula -> explosion fails
        $approvedFormulaV1 = $this->formulaService->approve($draftFormulaV1, $this->actor, '2026-01-01', '2026-06-30');
        $approvedBomV1 = $this->bomService->approve($draftBomV1, $this->actor, '2026-01-01', '2026-12-31');

        // Outside pinned formula effective window
        try {
            $this->explosionService->explode($approvedBomV1, 10, asOf: Carbon::parse('2026-08-01'));
            $this->fail('Expected BomException when pinned formula version is expired on asOf date.');
        } catch (BomException) {
            $this->addToAssertionCount(1);
        }

        // Retire pinned formula -> fails even inside original window
        $this->formulaService->retire($approvedFormulaV1, $this->actor);
        $this->expectException(BomException::class);
        $this->explosionService->explode($approvedBomV1->fresh(), 10, asOf: Carbon::parse('2026-03-01'));
    }

    public function test_version_cloning_and_immutability(): void
    {
        $shirt = $this->makeProduct('SHRT-IMM', 'Immutable Shirt');
        $yarn = $this->makeProduct('YRN-IMM', 'Immutable Yarn');

        $bom = $this->bomService->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-IMM',
            'name' => 'Immutable BOM',
            'product_id' => $shirt->id,
            'base_quantity' => 1,
            'yield_unit_id' => $this->pc->id,
            'items' => [
                [
                    'component_product_id' => $yarn->id,
                    'quantity_mode' => BomItem::MODE_FIXED,
                    'fixed_quantity' => 0.25,
                    'unit_id' => $this->kg->id,
                ],
            ],
        ], $this->actor);

        $v1 = $this->bomService->approve($bom->versions->first(), $this->actor, '2026-01-01', '2026-06-30');

        // Approved BOM version cannot be edited
        try {
            $this->bomService->updateVersion($v1, ['base_quantity' => 10], $this->actor);
            $this->fail('Expected BomException on editing approved BOM version.');
        } catch (BomException) {
            $this->addToAssertionCount(1);
        }

        // Clone to v2 draft
        $v2 = $this->bomService->createNewVersion($bom, $this->actor, $v1);
        $this->assertSame(2, $v2->version_no);
        $this->assertSame(BomVersion::STATUS_DRAFT, $v2->status);
        $this->assertCount(1, $v2->items);
    }

    private function makeProduct(string $code, string $name): Product
    {
        return Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->productType->id,
            'code' => $code,
            'name' => $name,
            'is_active' => true,
        ]);
    }
}
