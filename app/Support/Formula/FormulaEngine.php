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

use App\Models\FormulaCalculationSnapshot;
use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;

class FormulaEngine
{
    public function __construct(
        private readonly FormulaParser $parser,
        private readonly FormulaEvaluator $evaluator,
        private readonly UnitConverter $unitConverter,
    ) {}

    /**
     * @param  array<string, mixed>  $inputs
     *
     * @throws FormulaException
     */
    public function evaluate(
        FormulaVersion $version,
        array $inputs,
        ?Product $product = null,
        int|Unit|string|null $targetOutputUnit = null,
        ?User $actor = null,
        bool $persistSnapshot = false,
        ?string $contextType = null,
        ?int $contextId = null,
    ): FormulaEvaluationResult {
        $version->loadMissing(['formula', 'outputUnit', 'variables.unit', 'conditions']);

        $resolvedVars = [];
        $inputsSnapshot = [];

        foreach ($version->variables as $variable) {
            $entry = $this->resolveVariableInput($variable, $inputs, $product);

            if ($entry === null) {
                continue;
            }

            $resolvedVars[$variable->code] = $entry['converted_value'];
            $inputsSnapshot[$variable->code] = [
                'raw_value' => $entry['raw_value'],
                'input_unit_code' => $entry['input_unit_code'],
                'converted_value' => $entry['converted_value'],
                'target_unit_code' => $entry['target_unit_code'],
                'conversion_factor' => $entry['conversion_factor'],
            ];
        }

        // Step 2: Evaluate active conditions ordered by priority ASC, id ASC
        $expressionToRun = $version->expression;
        $matchedConditionLabel = null;

        $activeConditions = $version->conditions
            ->where('is_active', true)
            ->sortBy([['priority', 'asc'], ['id', 'asc']]);

        foreach ($activeConditions as $condition) {
            $condAst = $this->parser->parse($condition->condition_expression);
            $condValue = $this->evaluator->evaluate($condAst, $resolvedVars, false);

            if ($this->isTruthy($condValue)) {
                $expressionToRun = $condition->override_expression;
                $matchedConditionLabel = $condition->label;

                break;
            }
        }

        // Step 3: Parse & evaluate selected numeric expression
        $ast = $this->parser->parse($expressionToRun);
        $rawResult = (float) $this->evaluator->evaluate($ast, $resolvedVars, true);

        // Step 4: Wastage allowance
        $wastagePct = (float) $version->wastage_pct;
        $wastageAmount = $rawResult * ($wastagePct / 100.0);
        $afterWastage = $rawResult + $wastageAmount;

        // Step 5: Min/max clamping in version output unit
        $clampedMin = false;
        $clampedMax = false;
        $clamped = $afterWastage;

        if ($version->min_result !== null && $clamped < (float) $version->min_result) {
            $clamped = (float) $version->min_result;
            $clampedMin = true;
        }

        if ($version->max_result !== null && $clamped > (float) $version->max_result) {
            $clamped = (float) $version->max_result;
            $clampedMax = true;
        }

        // Step 6: Precision & rounding
        $precision = max(0, min(6, (int) $version->precision));
        $roundingMode = (string) ($version->rounding_mode ?: FormulaVersion::ROUNDING_HALF_UP);
        $roundedResult = $this->applyRounding($clamped, $precision, $roundingMode);

        // Step 7: Optional target output unit conversion
        $sourceOutputUnit = $version->outputUnit;
        $finalOutputUnit = $sourceOutputUnit;
        $finalResult = $roundedResult;

        if ($targetOutputUnit !== null) {
            $resolvedTargetUnit = $this->resolveUnit($targetOutputUnit);

            if ($resolvedTargetUnit->id !== $sourceOutputUnit->id) {
                try {
                    $finalResult = $this->unitConverter->convert(
                        $roundedResult,
                        $sourceOutputUnit,
                        $resolvedTargetUnit,
                        $product,
                        UnitConverter::PRECISION,
                    );
                } catch (UnitConversionException $e) {
                    throw new FormulaException(
                        "Cannot convert formula output from {$sourceOutputUnit->code} to {$resolvedTargetUnit->code}: {$e->getMessage()}",
                    );
                }
            }

            $finalOutputUnit = $resolvedTargetUnit;
        }

        // Step 8: Optional immutable snapshot persistence
        $snapshotId = null;

        if ($persistSnapshot) {
            $snapshot = FormulaCalculationSnapshot::create([
                'company_id' => $version->company_id,
                'formula_id' => $version->formula_id,
                'formula_version_id' => $version->id,
                'version_no' => $version->version_no,
                'expression_snapshot' => $expressionToRun,
                'matched_condition_label' => $matchedConditionLabel,
                'inputs_snapshot' => $inputsSnapshot,
                'raw_result' => round($rawResult, 6),
                'wastage_pct' => round($wastagePct, 6),
                'wastage_amount' => round($wastageAmount, 6),
                'clamped_min' => $clampedMin,
                'clamped_max' => $clampedMax,
                'precision' => $precision,
                'rounding_mode' => $roundingMode,
                'source_output_unit_id' => $sourceOutputUnit->id,
                'output_unit_id' => $finalOutputUnit->id,
                'final_result' => round($finalResult, 6),
                'context_type' => $contextType,
                'context_id' => $contextId,
                'calculated_by' => $actor?->id,
            ]);

            $snapshotId = $snapshot->id;
        }

        return new FormulaEvaluationResult(
            formulaId: $version->formula_id,
            formulaVersionId: $version->id,
            versionNo: (int) $version->version_no,
            expressionUsed: $expressionToRun,
            matchedConditionLabel: $matchedConditionLabel,
            inputsSnapshot: $inputsSnapshot,
            rawResult: round($rawResult, 6),
            wastagePct: round($wastagePct, 6),
            wastageAmount: round($wastageAmount, 6),
            clampedMin: $clampedMin,
            clampedMax: $clampedMax,
            precision: $precision,
            roundingMode: $roundingMode,
            sourceOutputUnitId: $sourceOutputUnit->id,
            sourceOutputUnitCode: $sourceOutputUnit->code,
            outputUnitId: $finalOutputUnit->id,
            outputUnitCode: $finalOutputUnit->code,
            finalResult: $finalResult,
            snapshotId: $snapshotId,
        );
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array{raw_value: mixed, input_unit_code: ?string, converted_value: int|float|bool|string, target_unit_code: ?string, conversion_factor: float}|null
     */
    private function resolveVariableInput(FormulaVariable $variable, array $inputs, ?Product $product): ?array
    {
        if (in_array($variable->data_type, [FormulaVariable::TYPE_BOOLEAN, FormulaVariable::TYPE_TEXT], true) && $variable->unit_id !== null) {
            throw new FormulaException(
                "Variable '{$variable->code}' of type '{$variable->data_type}' cannot declare a physical unit.",
            );
        }

        $provided = $inputs[$variable->code] ?? null;
        $rawInputUnit = null;
        $rawValue = null;

        if (is_array($provided)) {
            $rawValue = $provided['value'] ?? null;
            $rawInputUnit = $provided['unit_id'] ?? $provided['unit'] ?? $provided['unit_code'] ?? null;

            if ($rawInputUnit === '') {
                $rawInputUnit = null;
            }
        } else {
            $rawValue = $provided;
        }

        if ($rawValue === null || $rawValue === '') {
            if ($variable->default_value !== null && $variable->default_value !== '') {
                $rawValue = $variable->default_value;
            } elseif ($variable->is_required) {
                throw new FormulaException("Required variable '{$variable->code}' is missing.");
            } else {
                return null;
            }
        }

        $castValue = $this->castValue($variable, $rawValue);
        $targetUnit = $variable->unit;
        $targetUnitCode = $targetUnit?->code;
        $inputUnitCode = null;
        $conversionFactor = 1.0;
        $convertedValue = $castValue;

        if ($rawInputUnit !== null) {
            $resolvedInputUnit = $this->resolveUnit($rawInputUnit);
            $inputUnitCode = $resolvedInputUnit->code;

            if ($variable->unit_id === null || $targetUnit === null) {
                throw new FormulaException(
                    "Variable '{$variable->code}' is dimensionless and does not accept unit '{$inputUnitCode}'.",
                );
            }

            try {
                $conversionFactor = $this->unitConverter->factor($resolvedInputUnit, $targetUnit, $product);
                $convertedValue = $this->unitConverter->convert(
                    (float) $castValue,
                    $resolvedInputUnit,
                    $targetUnit,
                    $product,
                    UnitConverter::PRECISION,
                );
            } catch (UnitConversionException $e) {
                throw new FormulaException(
                    "Variable '{$variable->code}' expects unit {$targetUnit->code}: {$e->getMessage()}",
                );
            }
        } elseif ($targetUnit !== null) {
            $inputUnitCode = $targetUnit->code;
        }

        if (in_array($variable->data_type, [FormulaVariable::TYPE_DECIMAL, FormulaVariable::TYPE_INTEGER], true)) {
            $numeric = (float) $convertedValue;

            if ($variable->min_value !== null && $numeric < (float) $variable->min_value) {
                throw new FormulaException(
                    "Variable '{$variable->code}' value {$numeric} is below minimum {$variable->min_value}.",
                );
            }

            if ($variable->max_value !== null && $numeric > (float) $variable->max_value) {
                throw new FormulaException(
                    "Variable '{$variable->code}' value {$numeric} exceeds maximum {$variable->max_value}.",
                );
            }
        }

        return [
            'raw_value' => $castValue,
            'input_unit_code' => $inputUnitCode,
            'converted_value' => $convertedValue,
            'target_unit_code' => $targetUnitCode,
            'conversion_factor' => $conversionFactor,
        ];
    }

    private function castValue(FormulaVariable $variable, mixed $value): int|float|bool|string
    {
        return match ($variable->data_type) {
            FormulaVariable::TYPE_DECIMAL => $this->castDecimal($variable->code, $value),
            FormulaVariable::TYPE_INTEGER => $this->castInteger($variable->code, $value),
            FormulaVariable::TYPE_BOOLEAN => $this->castBoolean($value),
            FormulaVariable::TYPE_TEXT => (string) $value,
            default => throw new FormulaException("Unsupported variable data type '{$variable->data_type}'."),
        };
    }

    private function castDecimal(string $code, mixed $value): float
    {
        if (is_bool($value) || ! is_numeric($value)) {
            throw new FormulaException("Variable '{$code}' must be a valid decimal number.");
        }

        $float = (float) $value;

        if (! is_finite($float)) {
            throw new FormulaException("Variable '{$code}' must be finite.");
        }

        return $float;
    }

    private function castInteger(string $code, mixed $value): int
    {
        if (is_bool($value) || ! is_numeric($value)) {
            throw new FormulaException("Variable '{$code}' must be a valid integer.");
        }

        $float = (float) $value;

        if (! is_finite($float) || abs($float - round($float)) > 1e-9) {
            throw new FormulaException("Variable '{$code}' must be a whole integer.");
        }

        return (int) round($float);
    }

    private function castBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value != 0.0;
        }

        $normalized = strtolower(trim((string) $value));

        if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }

        if (in_array($normalized, ['0', 'false', 'no', 'off', ''], true)) {
            return false;
        }

        throw new FormulaException("Cannot cast '{$value}' to boolean.");
    }

    private function applyRounding(float $value, int $precision, string $mode): float
    {
        $factor = 10 ** $precision;

        return match ($mode) {
            FormulaVersion::ROUNDING_HALF_UP => round($value, $precision, PHP_ROUND_HALF_UP),
            FormulaVersion::ROUNDING_HALF_DOWN => round($value, $precision, PHP_ROUND_HALF_DOWN),
            FormulaVersion::ROUNDING_HALF_EVEN => round($value, $precision, PHP_ROUND_HALF_EVEN),
            FormulaVersion::ROUNDING_CEIL => ceil(round($value * $factor, 9)) / $factor,
            FormulaVersion::ROUNDING_FLOOR => floor(round($value * $factor, 9)) / $factor,
            default => throw new FormulaException("Unsupported rounding mode '{$mode}'."),
        };
    }

    private function resolveUnit(Unit|int|string $unit): Unit
    {
        if ($unit instanceof Unit) {
            return $unit;
        }

        $resolved = is_int($unit) || ctype_digit((string) $unit)
            ? Unit::find((int) $unit)
            : Unit::query()->where('code', strtoupper((string) $unit))->first();

        if ($resolved === null) {
            throw new FormulaException("Unknown unit '{$unit}'.");
        }

        return $resolved;
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return $value !== '' && strtolower($value) !== 'false' && $value !== '0';
        }

        return abs((float) $value) >= 1e-12;
    }
}
