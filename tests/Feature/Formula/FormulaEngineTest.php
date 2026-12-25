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

namespace Tests\Feature\Formula;

use App\Models\Company;
use App\Models\FormulaCalculationSnapshot;
use App\Models\FormulaType;
use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Models\Unit;
use App\Models\User;
use App\Support\Formula\FormulaEngine;
use App\Support\Formula\FormulaException;
use App\Support\Formula\FormulaService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class FormulaEngineTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $actor;

    private FormulaType $type;

    private FormulaService $service;

    private FormulaEngine $engine;

    private Unit $m;

    private Unit $cm;

    private Unit $kg;

    private Unit $g;

    private Unit $pc;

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

        $this->type = FormulaType::create([
            'company_id' => $this->company->id,
            'code' => 'CONS',
            'name' => 'Consumption',
            'is_active' => true,
        ]);

        $this->service = app(FormulaService::class);
        $this->engine = app(FormulaEngine::class);

        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->cm = Unit::where('code', 'CM')->firstOrFail();
        $this->kg = Unit::where('code', 'KG')->firstOrFail();
        $this->g = Unit::where('code', 'G')->firstOrFail();
        $this->pc = Unit::where('code', 'PC')->firstOrFail();
    }

    public function test_evaluates_doc_9_4_consumption_dye_gsm_and_size_scenarios(): void
    {
        // 1. Shirt fabric consumption: 1000 * 1.8 M * 1.05 = 1890 M
        $shirtFormula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-SHIRT-FAB',
            'name' => 'Shirt Fabric Consumption',
            'expression' => 'pieces * length_per_piece * allowance',
            'output_unit_id' => $this->m->id,
            'variables' => [
                ['code' => 'pieces', 'label' => 'Pieces', 'data_type' => 'integer'],
                ['code' => 'length_per_piece', 'label' => 'Length / Pc', 'data_type' => 'decimal', 'unit_id' => $this->m->id],
                ['code' => 'allowance', 'label' => 'Allowance', 'data_type' => 'decimal', 'default_value' => '1.05'],
            ],
        ], $this->actor);

        $res1 = $this->engine->evaluate($shirtFormula->versions->first(), [
            'pieces' => 1000,
            'length_per_piece' => ['value' => 180, 'unit_id' => $this->cm->id],
        ]);
        $this->assertEqualsWithDelta(1890.0, $res1->finalResult, 1e-6);

        // 2. Dyeing chemical consumption: 500 KG * 2% = 10 KG (and 500000 G = 10 KG)
        $dyeFormula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-DYE-CHEM',
            'name' => 'Dyeing Chemical',
            'expression' => 'fabric_weight * (chemical_pct / 100)',
            'output_unit_id' => $this->kg->id,
            'variables' => [
                ['code' => 'fabric_weight', 'label' => 'Fabric Weight', 'data_type' => 'decimal', 'unit_id' => $this->kg->id],
                ['code' => 'chemical_pct', 'label' => 'Chemical %', 'data_type' => 'decimal'],
            ],
        ], $this->actor);

        $res2 = $this->engine->evaluate($dyeFormula->versions->first(), [
            'fabric_weight' => ['value' => 500000, 'unit' => 'G'],
            'chemical_pct' => 2,
        ]);
        $this->assertEqualsWithDelta(10.0, $res2->finalResult, 1e-6);

        // 3. Fabric weight from GSM: (100 M * 1.5 M * 180) / 1000 = 27 KG
        $gsmFormula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-FAB-GSM',
            'name' => 'Fabric Weight from GSM',
            'expression' => '(length * width * gsm) / 1000',
            'output_unit_id' => $this->kg->id,
            'variables' => [
                ['code' => 'length', 'label' => 'Length', 'data_type' => 'decimal', 'unit_id' => $this->m->id],
                ['code' => 'width', 'label' => 'Width', 'data_type' => 'decimal', 'unit_id' => $this->m->id],
                ['code' => 'gsm', 'label' => 'GSM', 'data_type' => 'decimal'],
            ],
        ], $this->actor);

        $res3 = $this->engine->evaluate($gsmFormula->versions->first(), [
            'length' => ['value' => 100, 'unit_id' => $this->m->id],
            'width' => ['value' => 150, 'unit_id' => $this->cm->id],
            'gsm' => 180,
        ]);
        $this->assertEqualsWithDelta(27.0, $res3->finalResult, 1e-6);

        // 4. Size-based conditional formula (S=1.6, M=1.8, L=2.0, XL=2.2, XXL=2.4) + 5% wastage
        $sizeFormula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-SHIRT-SIZE',
            'name' => 'Shirt Size Formula',
            'expression' => 'pieces * 1.8',
            'output_unit_id' => $this->m->id,
            'wastage_pct' => 5.0,
            'variables' => [
                ['code' => 'pieces', 'label' => 'Pieces', 'data_type' => 'integer'],
                ['code' => 'size', 'label' => 'Size', 'data_type' => 'text'],
            ],
            'conditions' => [
                ['priority' => 10, 'label' => 'Size S', 'condition_expression' => "size == 'S'", 'override_expression' => 'pieces * 1.6'],
                ['priority' => 20, 'label' => 'Size M', 'condition_expression' => "size == 'M'", 'override_expression' => 'pieces * 1.8'],
                ['priority' => 30, 'label' => 'Size L', 'condition_expression' => "size == 'L'", 'override_expression' => 'pieces * 2.0'],
                ['priority' => 40, 'label' => 'Size XL', 'condition_expression' => "size == 'XL'", 'override_expression' => 'pieces * 2.2'],
                ['priority' => 50, 'label' => 'Size XXL', 'condition_expression' => "size == 'XXL'", 'override_expression' => 'pieces * 2.4'],
            ],
        ], $this->actor);

        $res4 = $this->engine->evaluate($sizeFormula->versions->first(), [
            'pieces' => 100,
            'size' => 'XL',
        ]);
        $this->assertSame('Size XL', $res4->matchedConditionLabel);
        $this->assertEqualsWithDelta(220.0, $res4->rawResult, 1e-6);
        $this->assertEqualsWithDelta(11.0, $res4->wastageAmount, 1e-6);
        $this->assertEqualsWithDelta(231.0, $res4->finalResult, 1e-6);
    }

    public function test_rejects_incompatible_units_and_units_on_dimensionless_boolean_text_variables(): void
    {
        $formula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-UNIT-GUARD',
            'name' => 'Unit Guard',
            'expression' => 'length * count',
            'output_unit_id' => $this->m->id,
            'variables' => [
                ['code' => 'length', 'label' => 'Length', 'data_type' => 'decimal', 'unit_id' => $this->m->id],
                ['code' => 'count', 'label' => 'Count', 'data_type' => 'integer'],
            ],
        ], $this->actor);

        $version = $formula->versions->first();

        // Incompatible dimension: KG into M
        try {
            $this->engine->evaluate($version, [
                'length' => ['value' => 10, 'unit_id' => $this->kg->id],
                'count' => 2,
            ]);
            $this->fail('Expected FormulaException for incompatible unit.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        // Physical unit passed to dimensionless variable
        try {
            $this->engine->evaluate($version, [
                'length' => 10,
                'count' => ['value' => 2, 'unit_id' => $this->m->id],
            ]);
            $this->fail('Expected FormulaException for unit passed to dimensionless variable.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        // Boolean / text variable declaring a physical unit rejected on save
        $this->expectException(FormulaException::class);
        $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-BOOL-UNIT',
            'name' => 'Bad Boolean Unit',
            'expression' => 'IF(flag, 1, 2)',
            'output_unit_id' => $this->pc->id,
            'variables' => [
                ['code' => 'flag', 'label' => 'Flag', 'data_type' => FormulaVariable::TYPE_BOOLEAN, 'unit_id' => $this->kg->id],
            ],
        ], $this->actor);
    }

    public function test_applies_clamping_rounding_modes_output_conversion_and_immutable_snapshots(): void
    {
        $formula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-CLAMP-ROUND',
            'name' => 'Clamp & Round',
            'expression' => 'x / 3',
            'output_unit_id' => $this->kg->id,
            'min_result' => 1.0,
            'max_result' => 5.0,
            'precision' => 2,
            'rounding_mode' => FormulaVersion::ROUNDING_CEIL,
            'variables' => [
                ['code' => 'x', 'label' => 'X', 'data_type' => 'decimal'],
            ],
        ], $this->actor);

        $version = $formula->versions->first();

        // Ceil rounding + target unit conversion KG -> G + persisted snapshot
        $res = $this->engine->evaluate(
            version: $version,
            inputs: ['x' => 10],
            targetOutputUnit: $this->g,
            actor: $this->actor,
            persistSnapshot: true,
            contextType: 'manual_preview',
            contextId: 99,
        );

        // 10 / 3 = 3.3333... -> ceil(2dp) = 3.34 KG -> 3340 G
        $this->assertFalse($res->clampedMin);
        $this->assertFalse($res->clampedMax);
        $this->assertEqualsWithDelta(3340.0, $res->finalResult, 1e-6);
        $this->assertNotNull($res->snapshotId);

        $snapshot = FormulaCalculationSnapshot::findOrFail($res->snapshotId);
        $this->assertSame('manual_preview', $snapshot->context_type);
        $this->assertSame(99, $snapshot->context_id);
        $this->assertSame($this->kg->id, $snapshot->source_output_unit_id);
        $this->assertSame($this->g->id, $snapshot->output_unit_id);

        // Clamping checks
        $clampedMin = $this->engine->evaluate($version, ['x' => 1]);
        $this->assertTrue($clampedMin->clampedMin);
        $this->assertEqualsWithDelta(1.0, $clampedMin->finalResult, 1e-6);

        $clampedMax = $this->engine->evaluate($version, ['x' => 30]);
        $this->assertTrue($clampedMax->clampedMax);
        $this->assertEqualsWithDelta(5.0, $clampedMax->finalResult, 1e-6);

        // Snapshot immutability (updating and deleting throw LogicException)
        try {
            $snapshot->update(['final_result' => 999.0]);
            $this->fail('Expected LogicException on snapshot update.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        $snapshot->delete();
    }
}
