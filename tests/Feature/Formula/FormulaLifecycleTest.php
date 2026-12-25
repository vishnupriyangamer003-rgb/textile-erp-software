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
use App\Models\FormulaType;
use App\Models\FormulaVersion;
use App\Models\Unit;
use App\Models\User;
use App\Support\Formula\FormulaException;
use App\Support\Formula\FormulaService;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormulaLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $actor;

    private FormulaType $type;

    private FormulaService $service;

    private Unit $m;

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
        $this->m = Unit::where('code', 'M')->firstOrFail();
    }

    public function test_approval_requires_passing_tests_and_locks_version_against_edits(): void
    {
        $formula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-LIFE-1',
            'name' => 'Lifecycle Formula',
            'expression' => 'pieces * 1.8',
            'output_unit_id' => $this->m->id,
            'variables' => [
                ['code' => 'pieces', 'label' => 'Pieces', 'data_type' => 'integer'],
            ],
            'tests' => [
                [
                    'name' => 'Wrong expected initially',
                    'inputs_json' => ['pieces' => 100],
                    'expected_result' => 200.0,
                    'tolerance' => 0.001,
                ],
            ],
        ], $this->actor);

        $v1 = $formula->versions->first();

        // Approval blocked because stored test fails
        try {
            $this->service->approve($v1, $this->actor, '2026-01-01', '2026-12-31');
            $this->fail('Expected FormulaException when test case fails.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        $v1->refresh();
        $this->assertSame(FormulaVersion::STATUS_DRAFT, $v1->status);
        $this->assertFalse($v1->tests()->first()->last_passed);

        // Fix test expected result and approve
        $this->service->syncTests($v1, [
            [
                'name' => 'Correct expected',
                'inputs_json' => ['pieces' => 100],
                'expected_result' => 180.0,
                'tolerance' => 0.001,
            ],
        ]);

        $approved = $this->service->approve($v1, $this->actor, '2026-01-01', '2026-12-31');
        $this->assertSame(FormulaVersion::STATUS_APPROVED, $approved->status);
        $this->assertTrue($approved->tests()->first()->last_passed);
        $this->assertEqualsWithDelta(180.0, (float) $approved->tests()->first()->last_actual_result, 1e-6);

        // Approved version is immutable
        $this->expectException(FormulaException::class);
        $this->service->updateVersion($approved, ['expression' => 'pieces * 2.0'], $this->actor);
    }

    public function test_cloning_overlap_rejection_retire_and_active_resolution(): void
    {
        $formula = $this->service->createFormula([
            'company_id' => $this->company->id,
            'formula_type_id' => $this->type->id,
            'code' => 'FRM-LIFE-2',
            'name' => 'Versioned Formula',
            'expression' => 'pieces * 1.5',
            'output_unit_id' => $this->m->id,
            'variables' => [
                ['code' => 'pieces', 'label' => 'Pieces', 'data_type' => 'integer'],
            ],
            'tests' => [
                ['name' => 'T1', 'inputs_json' => ['pieces' => 10], 'expected_result' => 15.0],
            ],
        ], $this->actor);

        $v1 = $this->service->approve($formula->versions->first(), $this->actor, '2026-01-01', '2026-06-30');

        // Clone to v2 draft
        $v2 = $this->service->createNewVersion($formula, $this->actor, $v1);
        $this->assertSame(2, $v2->version_no);
        $this->assertSame(FormulaVersion::STATUS_DRAFT, $v2->status);
        $this->assertCount(1, $v2->variables);
        $this->assertCount(1, $v2->tests);

        // Overlapping window with v1 is rejected
        try {
            $this->service->approve($v2, $this->actor, '2026-06-01', '2026-12-31');
            $this->fail('Expected FormulaException on overlapping effective window.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        // Non-overlapping window succeeds
        $v2 = $this->service->approve($v2, $this->actor, '2026-07-01', '2026-12-31');
        $this->assertSame(FormulaVersion::STATUS_APPROVED, $v2->status);

        // Active version resolution respects asOf date
        $this->assertSame($v1->id, $this->service->resolveActiveVersion($formula, Carbon::parse('2026-03-15'))->id);
        $this->assertSame($v2->id, $this->service->resolveActiveVersion($formula, Carbon::parse('2026-08-15'))->id);

        // Outside effective range raises FormulaException
        try {
            $this->service->resolveActiveVersion($formula, Carbon::parse('2027-01-05'));
            $this->fail('Expected FormulaException for expired formula.');
        } catch (FormulaException) {
            $this->addToAssertionCount(1);
        }

        // Retire v2 -> resolution on 2026-08-15 fails
        $this->service->retire($v2, $this->actor);
        $this->expectException(FormulaException::class);
        $this->service->resolveActiveVersion($formula, Carbon::parse('2026-08-15'));
    }
}
