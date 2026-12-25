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
use App\Models\QualityStandard;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create / update a quality standard together with its criteria set.
 *
 * The `applies_to` axis is what makes "criteria by product type / item /
 * receipt" data instead of code, so the matching scope column is required and
 * every OTHER scope column is cleared before validation — a standard scoped to
 * a product must not keep a stale receipt id lying around.
 */
class StoreQualityStandardRequest extends FormRequest
{
    public function authorize(): bool
    {
        $standard = $this->route('standard');

        return $standard === null || $standard->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();
        $standardId = $this->route('standard')?->id;

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('quality_standards', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($standardId),
            ],
            'name' => ['required', 'string', 'max:128'],
            'applies_to' => ['required', 'string', Rule::in(QualityStandard::APPLIES_TO)],
            'product_type_id' => [
                'required_if:applies_to,product_type',
                'nullable',
                'integer',
                Rule::exists('product_types', 'id')->where('company_id', $companyId),
            ],
            'product_id' => [
                'required_if:applies_to,product',
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where('company_id', $companyId),
            ],
            'goods_receipt_id' => [
                'required_if:applies_to,receipt',
                'nullable',
                'integer',
                Rule::exists('goods_receipts', 'id')->where('company_id', $companyId),
            ],
            'inspection_stage' => ['required', 'string', Rule::in(QualityStandard::STAGES)],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],

            'criteria' => ['required', 'array', 'min:1'],
            'criteria.*.id' => ['nullable', 'integer'],
            'criteria.*.name' => ['required', 'string', 'max:128'],
            'criteria.*.data_type' => ['required', 'string', Rule::in(QualityCriterion::DATA_TYPES)],
            'criteria.*.unit_id' => [
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where('is_active', true),
            ],
            'criteria.*.min_value' => ['nullable', 'numeric'],
            'criteria.*.max_value' => ['nullable', 'numeric'],
            'criteria.*.is_mandatory' => ['sometimes', 'boolean'],
            'criteria.*.sort_order' => ['nullable', 'integer', 'between:0,9999'],
            'criteria.*.help_text' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $criteria = $this->input('criteria');

            if (! is_array($criteria)) {
                return;
            }

            $names = [];

            foreach ($criteria as $index => $criterion) {
                if (! is_array($criterion)) {
                    continue;
                }

                $type = (string) ($criterion['data_type'] ?? '');
                $isNumeric = in_array($type, [
                    QualityCriterion::TYPE_DECIMAL,
                    QualityCriterion::TYPE_INTEGER,
                    QualityCriterion::TYPE_MEASUREMENT,
                ], true);

                $min = $criterion['min_value'] ?? null;
                $max = $criterion['max_value'] ?? null;

                if (! $isNumeric && ($min !== null && $min !== '' || $max !== null && $max !== '')) {
                    $validator->errors()->add(
                        "criteria.{$index}.min_value",
                        'Only numeric criteria can carry a min/max band.',
                    );
                }

                if ($min !== null && $min !== '' && $max !== null && $max !== '' && (float) $min > (float) $max) {
                    $validator->errors()->add(
                        "criteria.{$index}.max_value",
                        'The maximum must not be lower than the minimum.',
                    );
                }

                $name = strtolower(trim((string) ($criterion['name'] ?? '')));

                if ($name !== '' && in_array($name, $names, true)) {
                    $validator->errors()->add(
                        "criteria.{$index}.name",
                        'Each criterion needs a distinct name.',
                    );
                }

                $names[] = $name;
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        if (is_string($code)) {
            $trimmed = strtoupper(trim($code));
            $this->merge(['code' => $trimmed]);
        }

        // Scope hygiene, BEFORE the rules run: only the column the chosen
        // axis uses survives, so a product-scoped standard can never keep a
        // stale receipt id (and a stale id can never fail an exists rule).
        $wanted = match ((string) $this->input('applies_to')) {
            QualityStandard::APPLIES_PRODUCT_TYPE => 'product_type_id',
            QualityStandard::APPLIES_PRODUCT => 'product_id',
            QualityStandard::APPLIES_RECEIPT => 'goods_receipt_id',
            default => null,
        };

        foreach (['product_type_id', 'product_id', 'goods_receipt_id'] as $column) {
            if ($column !== $wanted) {
                $this->merge([$column => null]);
            }
        }

        foreach (['product_type_id', 'product_id', 'goods_receipt_id', 'branch_id', 'description'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }

        $criteria = $this->input('criteria');

        if (is_array($criteria)) {
            $normalized = [];

            foreach ($criteria as $index => $criterion) {
                if (! is_array($criterion)) {
                    continue;
                }

                foreach (['id', 'unit_id', 'min_value', 'max_value', 'sort_order'] as $field) {
                    if (($criterion[$field] ?? null) === '') {
                        $criterion[$field] = null;
                    }
                }

                if (($criterion['help_text'] ?? null) === '') {
                    $criterion['help_text'] = null;
                }

                $criterion['is_mandatory'] = $this->boolean("criteria.{$index}.is_mandatory");

                $normalized[] = $criterion;
            }

            $this->merge(['criteria' => $normalized]);
        }
    }

    public function attributes(): array
    {
        return [
            'applies_to' => 'scope',
            'inspection_stage' => 'inspection stage',
            'goods_receipt_id' => 'goods receipt',
            'criteria' => 'criteria',
            'criteria.*.name' => 'criterion name',
            'criteria.*.data_type' => 'criterion type',
        ];
    }
}
