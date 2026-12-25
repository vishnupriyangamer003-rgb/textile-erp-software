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

namespace App\Http\Requests\Quality;

use App\Models\QualityCriterion;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Save the measured readings of one inspection.
 *
 * A reading must be entered in the shape its criterion was configured with —
 * numbers in `measured_value`, everything else in `measured_text — and the
 * criterion must belong to this company. Whether a reading *passes* is decided
 * from the snapshotted band at save time, never re-derived later.
 */
class StoreInspectionResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $inspection = $this->route('inspection');

        return $inspection !== null && $inspection->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'results' => ['required', 'array', 'min:1'],
            'results.*.quality_criterion_id' => [
                'required',
                'integer',
                Rule::exists('quality_criteria', 'id')->where('company_id', $companyId),
            ],
            'results.*.measured_value' => ['nullable', 'numeric'],
            'results.*.measured_text' => ['nullable', 'string', 'max:255'],
            'results.*.note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $results = $this->input('results');

            if (! is_array($results)) {
                return;
            }

            $types = QualityCriterion::query()
                ->whereIn('id', collect($results)
                    ->filter(fn ($row) => is_array($row))
                    ->pluck('quality_criterion_id')
                    ->filter()
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values())
                ->pluck('data_type', 'id');

            foreach ($results as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $type = $types[(int) ($row['quality_criterion_id'] ?? 0)] ?? null;

                if ($type === null) {
                    continue;
                }

                $numeric = in_array($type, [
                    QualityCriterion::TYPE_DECIMAL,
                    QualityCriterion::TYPE_INTEGER,
                    QualityCriterion::TYPE_MEASUREMENT,
                ], true);

                $value = $row['measured_value'] ?? null;
                $text = $row['measured_text'] ?? null;

                if ($numeric && ($value === null || $value === '')) {
                    $validator->errors()->add("results.{$index}.measured_value", 'Enter the measured number for this criterion.');
                }

                if (! $numeric && ($text === null || trim((string) $text) === '')) {
                    $validator->errors()->add("results.{$index}.measured_text", 'Enter the measured reading for this criterion.');
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $results = $this->input('results');

        if (! is_array($results)) {
            return;
        }

        $normalized = [];

        foreach ($results as $row) {
            if (! is_array($row)) {
                continue;
            }

            foreach (['measured_value', 'measured_text', 'note'] as $field) {
                if (($row[$field] ?? null) === '') {
                    $row[$field] = null;
                }
            }

            $normalized[] = $row;
        }

        $this->merge(['results' => $normalized]);
    }

    public function attributes(): array
    {
        return [
            'results.*.quality_criterion_id' => 'criterion',
            'results.*.measured_value' => 'measured value',
            'results.*.measured_text' => 'measured reading',
        ];
    }
}
