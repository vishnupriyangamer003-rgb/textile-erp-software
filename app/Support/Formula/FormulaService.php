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

namespace App\Support\Formula;

use App\Models\Formula;
use App\Models\FormulaCondition;
use App\Models\FormulaTest;
use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class FormulaService
{
    public function __construct(
        private readonly FormulaParser $parser,
        private readonly FormulaEngine $engine,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws FormulaException
     */
    public function createFormula(array $data, User $actor): Formula
    {
        $variables = $data['variables'] ?? [];
        $conditions = $data['conditions'] ?? [];
        $tests = $data['tests'] ?? [];

        $this->validateDefinition(
            (string) ($data['expression'] ?? ''),
            $variables,
            $conditions,
            $data['min_result'] ?? null,
            $data['max_result'] ?? null,
            $data['effective_from'] ?? null,
            $data['effective_to'] ?? null,
        );

        return DB::transaction(function () use ($data, $actor, $variables, $conditions, $tests): Formula {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id);

            $formula = Formula::create([
                'company_id' => $companyId,
                'branch_id' => $data['branch_id'] ?? null,
                'formula_type_id' => (int) $data['formula_type_id'],
                'product_id' => $data['product_id'] ?? null,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actor->id,
            ]);

            $version = FormulaVersion::create([
                'company_id' => $companyId,
                'formula_id' => $formula->id,
                'version_no' => 1,
                'status' => FormulaVersion::STATUS_DRAFT,
                'expression' => trim((string) $data['expression']),
                'output_unit_id' => (int) $data['output_unit_id'],
                'wastage_pct' => (float) ($data['wastage_pct'] ?? 0),
                'min_result' => $data['min_result'] ?? null,
                'max_result' => $data['max_result'] ?? null,
                'precision' => (int) ($data['precision'] ?? 6),
                'rounding_mode' => (string) ($data['rounding_mode'] ?? FormulaVersion::ROUNDING_HALF_UP),
                'effective_from' => $data['effective_from'] ?? null,
                'effective_to' => $data['effective_to'] ?? null,
                'change_notes' => $data['change_notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->syncVariablesInternal($version, $variables);
            $this->syncConditionsInternal($version, $conditions);
            $this->syncTestsInternal($version, $tests);

            return $formula->fresh(['type', 'product', 'versions.variables.unit', 'versions.conditions', 'versions.tests']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws FormulaException
     */
    public function updateVersion(FormulaVersion $version, array $data, User $actor): FormulaVersion
    {
        $this->assertDraft($version);

        $variables = array_key_exists('variables', $data)
            ? $data['variables']
            : $version->variables()->get()->map(fn (FormulaVariable $v): array => $v->toArray())->all();

        $conditions = array_key_exists('conditions', $data)
            ? $data['conditions']
            : $version->conditions()->get()->map(fn (FormulaCondition $c): array => $c->toArray())->all();

        $expression = array_key_exists('expression', $data)
            ? (string) $data['expression']
            : (string) $version->expression;

        $minResult = array_key_exists('min_result', $data) ? $data['min_result'] : $version->min_result;
        $maxResult = array_key_exists('max_result', $data) ? $data['max_result'] : $version->max_result;
        $effectiveFrom = array_key_exists('effective_from', $data)
            ? $data['effective_from']
            : $version->effective_from?->toDateString();
        $effectiveTo = array_key_exists('effective_to', $data)
            ? $data['effective_to']
            : $version->effective_to?->toDateString();

        $this->validateDefinition(
            $expression,
            $variables,
            $conditions,
            $minResult,
            $maxResult,
            $effectiveFrom,
            $effectiveTo,
        );

        return DB::transaction(function () use ($version, $data, $expression, $variables, $conditions): FormulaVersion {
            $locked = FormulaVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);

            $locked->update([
                'expression' => trim($expression),
                'output_unit_id' => array_key_exists('output_unit_id', $data) ? (int) $data['output_unit_id'] : $locked->output_unit_id,
                'wastage_pct' => array_key_exists('wastage_pct', $data) ? (float) $data['wastage_pct'] : $locked->wastage_pct,
                'min_result' => array_key_exists('min_result', $data) ? $data['min_result'] : $locked->min_result,
                'max_result' => array_key_exists('max_result', $data) ? $data['max_result'] : $locked->max_result,
                'precision' => array_key_exists('precision', $data) ? (int) $data['precision'] : $locked->precision,
                'rounding_mode' => array_key_exists('rounding_mode', $data) ? (string) $data['rounding_mode'] : $locked->rounding_mode,
                'effective_from' => array_key_exists('effective_from', $data) ? $data['effective_from'] : $locked->effective_from,
                'effective_to' => array_key_exists('effective_to', $data) ? $data['effective_to'] : $locked->effective_to,
                'change_notes' => array_key_exists('change_notes', $data) ? $data['change_notes'] : $locked->change_notes,
            ]);

            if (array_key_exists('variables', $data)) {
                $this->syncVariablesInternal($locked, $variables);
            }

            if (array_key_exists('conditions', $data)) {
                $this->syncConditionsInternal($locked, $conditions);
            }

            if (array_key_exists('tests', $data)) {
                $this->syncTestsInternal($locked, $data['tests']);
            }

            return $locked->fresh(['formula', 'outputUnit', 'variables.unit', 'conditions', 'tests']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $variables
     *
     * @throws FormulaException
     */
    public function syncVariables(FormulaVersion $version, array $variables): void
    {
        $this->assertDraft($version);
        $conditions = $version->conditions()->get()->map(fn (FormulaCondition $c): array => $c->toArray())->all();
        $this->validateDefinition($version->expression, $variables, $conditions);

        DB::transaction(function () use ($version, $variables): void {
            $locked = FormulaVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);
            $this->syncVariablesInternal($locked, $variables);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $conditions
     *
     * @throws FormulaException
     */
    public function syncConditions(FormulaVersion $version, array $conditions): void
    {
        $this->assertDraft($version);
        $variables = $version->variables()->get()->map(fn (FormulaVariable $v): array => $v->toArray())->all();
        $this->validateDefinition($version->expression, $variables, $conditions);

        DB::transaction(function () use ($version, $conditions): void {
            $locked = FormulaVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);
            $this->syncConditionsInternal($locked, $conditions);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $tests
     *
     * @throws FormulaException
     */
    public function syncTests(FormulaVersion $version, array $tests): void
    {
        $this->assertDraft($version);

        DB::transaction(function () use ($version, $tests): void {
            $locked = FormulaVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);
            $this->syncTestsInternal($locked, $tests);
        });
    }

    /**
     * Clone an existing version (or latest) into a new draft version.
     * Locks parent Formula so concurrent version creation cannot race.
     *
     * @throws FormulaException
     */
    public function createNewVersion(Formula $formula, User $actor, ?FormulaVersion $sourceVersion = null): FormulaVersion
    {
        return DB::transaction(function () use ($formula, $actor, $sourceVersion): FormulaVersion {
            $lockedFormula = Formula::query()->whereKey($formula->id)->lockForUpdate()->firstOrFail();

            $template = $sourceVersion !== null
                ? FormulaVersion::query()
                    ->where('formula_id', $lockedFormula->id)
                    ->whereKey($sourceVersion->id)
                    ->with(['variables', 'conditions', 'tests'])
                    ->firstOrFail()
                : FormulaVersion::query()
                    ->where('formula_id', $lockedFormula->id)
                    ->orderByDesc('version_no')
                    ->with(['variables', 'conditions', 'tests'])
                    ->firstOrFail();

            $nextVersionNo = ((int) FormulaVersion::query()
                ->where('formula_id', $lockedFormula->id)
                ->max('version_no')) + 1;

            $draft = FormulaVersion::create([
                'company_id' => $lockedFormula->company_id,
                'formula_id' => $lockedFormula->id,
                'version_no' => $nextVersionNo,
                'status' => FormulaVersion::STATUS_DRAFT,
                'expression' => $template->expression,
                'output_unit_id' => $template->output_unit_id,
                'wastage_pct' => $template->wastage_pct,
                'min_result' => $template->min_result,
                'max_result' => $template->max_result,
                'precision' => $template->precision,
                'rounding_mode' => $template->rounding_mode,
                'effective_from' => null,
                'effective_to' => null,
                'change_notes' => "Cloned from v{$template->version_no}",
                'created_by' => $actor->id,
            ]);

            foreach ($template->variables as $variable) {
                FormulaVariable::create([
                    'company_id' => $lockedFormula->company_id,
                    'formula_version_id' => $draft->id,
                    'code' => $variable->code,
                    'label' => $variable->label,
                    'data_type' => $variable->data_type,
                    'unit_id' => $variable->unit_id,
                    'source_type' => $variable->source_type,
                    'source_attribute_id' => $variable->source_attribute_id,
                    'default_value' => $variable->default_value,
                    'min_value' => $variable->min_value,
                    'max_value' => $variable->max_value,
                    'is_required' => $variable->is_required,
                    'sort_order' => $variable->sort_order,
                ]);
            }

            foreach ($template->conditions as $condition) {
                FormulaCondition::create([
                    'company_id' => $lockedFormula->company_id,
                    'formula_version_id' => $draft->id,
                    'priority' => $condition->priority,
                    'label' => $condition->label,
                    'condition_expression' => $condition->condition_expression,
                    'override_expression' => $condition->override_expression,
                    'is_active' => $condition->is_active,
                ]);
            }

            foreach ($template->tests as $test) {
                FormulaTest::create([
                    'company_id' => $lockedFormula->company_id,
                    'formula_version_id' => $draft->id,
                    'name' => $test->name,
                    'inputs_json' => $test->inputs_json,
                    'expected_result' => $test->expected_result,
                    'tolerance' => $test->tolerance,
                ]);
            }

            return $draft->fresh(['formula', 'outputUnit', 'variables.unit', 'conditions', 'tests']);
        });
    }

    /**
     * @throws FormulaException
     */
    public function approve(
        FormulaVersion $version,
        User $actor,
        ?string $effectiveFrom = null,
        ?string $effectiveTo = null,
    ): FormulaVersion {
        // Force a fresh read: test cases may have been resynced on this instance.
        $version->load(['formula', 'variables.unit', 'conditions', 'tests', 'outputUnit']);

        $this->assertDraft($version);

        $fromDate = $effectiveFrom !== null
            ? Carbon::parse($effectiveFrom)->startOfDay()
            : ($version->effective_from?->copy()->startOfDay() ?? now()->startOfDay());

        $toDate = $effectiveTo !== null
            ? Carbon::parse($effectiveTo)->startOfDay()
            : $version->effective_to?->copy()->startOfDay();

        if ($toDate !== null && $fromDate->gt($toDate)) {
            throw new FormulaException('Effective from date must be on or before effective to date.');
        }

        // Re-validate expression & variables before approval
        $variables = $version->variables->map(fn (FormulaVariable $v): array => $v->toArray())->all();
        $conditions = $version->conditions->map(fn (FormulaCondition $c): array => $c->toArray())->all();
        $this->validateDefinition(
            $version->expression,
            $variables,
            $conditions,
            $version->min_result,
            $version->max_result,
        );

        // Test-case gate: all stored test cases must pass. Run them outside the
        // approval transaction so their pass/fail bookkeeping survives a refusal.
        $testSummary = $this->runTests($version);

        if ($testSummary['failed'] > 0) {
            throw new FormulaException(
                "Cannot approve formula version v{$version->version_no}: {$testSummary['failed']} of {$testSummary['total']} test case(s) failed.",
            );
        }

        return DB::transaction(function () use ($version, $actor, $fromDate, $toDate): FormulaVersion {
            $locked = FormulaVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);

            // Prevent overlapping effective windows among approved versions of the same formula
            $otherApproved = FormulaVersion::query()
                ->where('formula_id', $locked->formula_id)
                ->where('id', '!=', $locked->id)
                ->where('status', FormulaVersion::STATUS_APPROVED)
                ->lockForUpdate()
                ->get();

            foreach ($otherApproved as $existing) {
                if ($this->windowsOverlap($fromDate, $toDate, $existing->effective_from, $existing->effective_to)) {
                    throw new FormulaException(
                        "Effective window overlaps with approved version v{$existing->version_no}.",
                    );
                }
            }

            $locked->update([
                'status' => FormulaVersion::STATUS_APPROVED,
                'effective_from' => $fromDate->toDateString(),
                'effective_to' => $toDate?->toDateString(),
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            return $locked->fresh(['formula', 'outputUnit', 'variables.unit', 'conditions', 'tests']);
        });
    }

    /**
     * @throws FormulaException
     */
    public function retire(FormulaVersion $version, User $actor): FormulaVersion
    {
        return DB::transaction(function () use ($version, $actor): FormulaVersion {
            $locked = FormulaVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== FormulaVersion::STATUS_APPROVED) {
                throw new FormulaException('Only approved formula versions can be retired.');
            }

            $locked->update([
                'status' => FormulaVersion::STATUS_RETIRED,
                'retired_by' => $actor->id,
                'retired_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @throws FormulaException
     */
    public function resolveActiveVersion(Formula $formula, ?CarbonInterface $asOf = null): FormulaVersion
    {
        if (! $formula->is_active) {
            throw new FormulaException("Formula '{$formula->code}' is inactive.");
        }

        $date = ($asOf ?? now())->toDateString();

        $version = FormulaVersion::query()
            ->where('company_id', $formula->company_id)
            ->where('formula_id', $formula->id)
            ->where('status', FormulaVersion::STATUS_APPROVED)
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            })
            ->orderByDesc('version_no')
            ->first();

        if ($version === null) {
            throw new FormulaException(
                "Formula '{$formula->code}' has no approved active version as of {$date}.",
            );
        }

        return $version;
    }

    /**
     * @return array{total: int, passed: int, failed: int, results: array<int, array<string, mixed>>}
     */
    public function runTests(FormulaVersion $version): array
    {
        $version->loadMissing(['formula', 'outputUnit', 'variables.unit', 'conditions', 'tests']);
        $product = $version->formula?->product;

        $total = 0;
        $passed = 0;
        $failed = 0;
        $results = [];

        foreach ($version->tests as $test) {
            $total++;
            $actual = null;
            $error = null;
            $isPassed = false;

            try {
                $eval = $this->engine->evaluate(
                    version: $version,
                    inputs: $test->inputs_json ?? [],
                    product: $product,
                    persistSnapshot: false,
                );
                $actual = $eval->finalResult;
                $expected = (float) $test->expected_result;
                $tolerance = max(0.0, (float) $test->tolerance);
                $isPassed = abs($actual - $expected) <= ($tolerance + 1e-9);

                if (! $isPassed) {
                    $error = "Expected {$expected} ± {$tolerance}, got {$actual}.";
                }
            } catch (FormulaException $e) {
                $error = $e->getMessage();
                $isPassed = false;
            }

            $test->update([
                'last_actual_result' => $actual,
                'last_passed' => $isPassed,
                'last_error' => $error !== null ? mb_substr($error, 0, 255) : null,
                'last_run_at' => now(),
            ]);

            if ($isPassed) {
                $passed++;
            } else {
                $failed++;
            }

            $results[] = [
                'id' => $test->id,
                'name' => $test->name,
                'expected' => (float) $test->expected_result,
                'tolerance' => (float) $test->tolerance,
                'actual' => $actual,
                'passed' => $isPassed,
                'error' => $error,
            ];
        }

        return [
            'total' => $total,
            'passed' => $passed,
            'failed' => $failed,
            'results' => $results,
        ];
    }

    public function assertVersionEffectiveOn(FormulaVersion $version, CarbonInterface $asOf): void
    {
        if ($version->status !== FormulaVersion::STATUS_APPROVED) {
            throw new FormulaException(
                "Formula version v{$version->version_no} is '{$version->status}', not approved.",
            );
        }

        $date = $asOf->toDateString();

        if ($version->effective_from !== null && $version->effective_from->toDateString() > $date) {
            throw new FormulaException(
                "Formula version v{$version->version_no} is not yet effective until {$version->effective_from->toDateString()}.",
            );
        }

        if ($version->effective_to !== null && $version->effective_to->toDateString() < $date) {
            throw new FormulaException(
                "Formula version v{$version->version_no} expired on {$version->effective_to->toDateString()}.",
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $variables
     * @param  array<int, array<string, mixed>>  $conditions
     */
    private function validateDefinition(
        string $expression,
        array $variables,
        array $conditions,
        mixed $minResult = null,
        mixed $maxResult = null,
        ?string $effectiveFrom = null,
        ?string $effectiveTo = null,
    ): void {
        if ($effectiveFrom !== null && $effectiveTo !== null && Carbon::parse($effectiveFrom)->gt(Carbon::parse($effectiveTo))) {
            throw new FormulaException('Effective from date must be on or before effective to date.');
        }

        if ($minResult !== null && $maxResult !== null && (float) $minResult > (float) $maxResult) {
            throw new FormulaException('Minimum result cannot exceed maximum result.');
        }

        $declaredCodes = [];

        foreach ($variables as $var) {
            $code = trim((string) ($var['code'] ?? ''));

            if ($code === '' || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $code)) {
                throw new FormulaException("Invalid variable code '{$code}'.");
            }

            if (in_array($code, $declaredCodes, true)) {
                throw new FormulaException("Duplicate variable code '{$code}'.");
            }

            $dataType = (string) ($var['data_type'] ?? FormulaVariable::TYPE_DECIMAL);

            if (! in_array($dataType, FormulaVariable::TYPES, true)) {
                throw new FormulaException("Invalid data type '{$dataType}' for variable '{$code}'.");
            }

            $unitId = $var['unit_id'] ?? null;

            if (in_array($dataType, [FormulaVariable::TYPE_BOOLEAN, FormulaVariable::TYPE_TEXT], true) && $unitId !== null && $unitId !== '') {
                throw new FormulaException(
                    "Variable '{$code}' of type '{$dataType}' cannot have a physical unit.",
                );
            }

            $minVal = $var['min_value'] ?? null;
            $maxVal = $var['max_value'] ?? null;

            if ($minVal !== null && $minVal !== '' && $maxVal !== null && $maxVal !== '' && (float) $minVal > (float) $maxVal) {
                throw new FormulaException("Variable '{$code}' minimum value cannot exceed maximum value.");
            }

            $declaredCodes[] = $code;
        }

        $rootVars = $this->parser->extractVariables($expression);

        foreach ($rootVars as $usedVar) {
            if (! in_array($usedVar, $declaredCodes, true)) {
                throw new FormulaException("Unknown variable '{$usedVar}' referenced in formula expression.");
            }
        }

        foreach ($conditions as $condition) {
            $condExpr = (string) ($condition['condition_expression'] ?? '');
            $overExpr = (string) ($condition['override_expression'] ?? '');

            foreach ($this->parser->extractVariables($condExpr) as $usedVar) {
                if (! in_array($usedVar, $declaredCodes, true)) {
                    throw new FormulaException("Unknown variable '{$usedVar}' referenced in condition expression.");
                }
            }

            foreach ($this->parser->extractVariables($overExpr) as $usedVar) {
                if (! in_array($usedVar, $declaredCodes, true)) {
                    throw new FormulaException("Unknown variable '{$usedVar}' referenced in override expression.");
                }
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $variables
     */
    private function syncVariablesInternal(FormulaVersion $version, array $variables): void
    {
        $version->variables()->delete();

        foreach (array_values($variables) as $index => $var) {
            FormulaVariable::create([
                'company_id' => $version->company_id,
                'formula_version_id' => $version->id,
                'code' => trim((string) $var['code']),
                'label' => trim((string) ($var['label'] ?? $var['code'])),
                'data_type' => (string) ($var['data_type'] ?? FormulaVariable::TYPE_DECIMAL),
                'unit_id' => ! empty($var['unit_id']) ? (int) $var['unit_id'] : null,
                'source_type' => (string) ($var['source_type'] ?? FormulaVariable::SOURCE_MANUAL),
                'source_attribute_id' => ! empty($var['source_attribute_id']) ? (int) $var['source_attribute_id'] : null,
                'default_value' => $var['default_value'] ?? null,
                'min_value' => isset($var['min_value']) && $var['min_value'] !== '' ? (float) $var['min_value'] : null,
                'max_value' => isset($var['max_value']) && $var['max_value'] !== '' ? (float) $var['max_value'] : null,
                'is_required' => array_key_exists('is_required', $var) ? (bool) $var['is_required'] : true,
                'sort_order' => (int) ($var['sort_order'] ?? ($index + 1) * 10),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $conditions
     */
    private function syncConditionsInternal(FormulaVersion $version, array $conditions): void
    {
        $version->conditions()->delete();

        foreach (array_values($conditions) as $index => $cond) {
            FormulaCondition::create([
                'company_id' => $version->company_id,
                'formula_version_id' => $version->id,
                'priority' => (int) ($cond['priority'] ?? ($index + 1) * 10),
                'label' => trim((string) ($cond['label'] ?? 'Rule '.($index + 1))),
                'condition_expression' => trim((string) $cond['condition_expression']),
                'override_expression' => trim((string) $cond['override_expression']),
                'is_active' => array_key_exists('is_active', $cond) ? (bool) $cond['is_active'] : true,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $tests
     */
    private function syncTestsInternal(FormulaVersion $version, array $tests): void
    {
        $seenNames = [];

        foreach ($tests as $test) {
            $name = trim((string) ($test['name'] ?? ''));

            if ($name === '') {
                throw new FormulaException('Formula test case name is required.');
            }

            if (in_array($name, $seenNames, true)) {
                throw new FormulaException("Duplicate formula test case name '{$name}'.");
            }

            $seenNames[] = $name;
        }

        $version->tests()->delete();

        foreach ($tests as $test) {
            FormulaTest::create([
                'company_id' => $version->company_id,
                'formula_version_id' => $version->id,
                'name' => trim((string) $test['name']),
                'inputs_json' => is_array($test['inputs_json'] ?? null) ? $test['inputs_json'] : [],
                'expected_result' => (float) ($test['expected_result'] ?? 0),
                'tolerance' => isset($test['tolerance']) && $test['tolerance'] !== '' ? (float) $test['tolerance'] : 0.000001,
            ]);
        }
    }

    private function assertDraft(FormulaVersion $version): void
    {
        if ($version->status !== FormulaVersion::STATUS_DRAFT) {
            throw new FormulaException(
                "Formula version v{$version->version_no} is '{$version->status}' and cannot be modified. Create a new draft version instead.",
            );
        }
    }

    private function windowsOverlap(
        ?CarbonInterface $aStart,
        ?CarbonInterface $aEnd,
        ?CarbonInterface $bStart,
        ?CarbonInterface $bEnd,
    ): bool {
        $startA = $aStart?->copy()->startOfDay() ?? Carbon::create(1900, 1, 1);
        $endA = $aEnd?->copy()->endOfDay() ?? Carbon::create(9999, 12, 31);
        $startB = $bStart?->copy()->startOfDay() ?? Carbon::create(1900, 1, 1);
        $endB = $bEnd?->copy()->endOfDay() ?? Carbon::create(9999, 12, 31);

        return $startA->lte($endB) && $startB->lte($endA);
    }
}
