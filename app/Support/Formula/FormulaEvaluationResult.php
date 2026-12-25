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

final readonly class FormulaEvaluationResult
{
    /**
     * @param  array<string, array{raw_value: mixed, input_unit_code: ?string, converted_value: mixed, target_unit_code: ?string, conversion_factor: float}>  $inputsSnapshot
     */
    public function __construct(
        public int $formulaId,
        public int $formulaVersionId,
        public int $versionNo,
        public string $expressionUsed,
        public ?string $matchedConditionLabel,
        public array $inputsSnapshot,
        public float $rawResult,
        public float $wastagePct,
        public float $wastageAmount,
        public bool $clampedMin,
        public bool $clampedMax,
        public int $precision,
        public string $roundingMode,
        public int $sourceOutputUnitId,
        public string $sourceOutputUnitCode,
        public int $outputUnitId,
        public string $outputUnitCode,
        public float $finalResult,
        public ?int $snapshotId = null,
    ) {}
}
