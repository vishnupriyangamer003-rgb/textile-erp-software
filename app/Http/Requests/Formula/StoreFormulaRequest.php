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

namespace App\Http\Requests\Formula;

use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFormulaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'formula_type_id' => [
                'required',
                'integer',
                Rule::exists('formula_types', 'id')->where('company_id', $companyId),
            ],
            'product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where('company_id', $companyId),
            ],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId),
            ],
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('formulas', 'code')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],

            'expression' => ['required', 'string', 'max:2000'],
            'output_unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'wastage_pct' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'min_result' => ['nullable', 'numeric'],
            'max_result' => ['nullable', 'numeric'],
            'precision' => ['nullable', 'integer', 'min:0', 'max:6'],
            'rounding_mode' => ['nullable', Rule::in(FormulaVersion::ROUNDING_MODES)],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'change_notes' => ['nullable', 'string', 'max:1000'],

            'variables' => ['nullable', 'array'],
            'variables.*.code' => ['required', 'string', 'max:50', 'regex:/^[a-zA-Z_][a-zA-Z0-9_]*$/'],
            'variables.*.label' => ['nullable', 'string', 'max:150'],
            'variables.*.data_type' => ['nullable', Rule::in(FormulaVariable::TYPES)],
            'variables.*.unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'variables.*.source_type' => ['nullable', Rule::in(FormulaVariable::SOURCES)],
            'variables.*.source_attribute_id' => ['nullable', 'integer', Rule::exists('product_attributes', 'id')->where('company_id', $companyId)],
            'variables.*.default_value' => ['nullable', 'string', 'max:150'],
            'variables.*.min_value' => ['nullable', 'numeric'],
            'variables.*.max_value' => ['nullable', 'numeric'],
            'variables.*.is_required' => ['nullable', 'boolean'],

            'conditions' => ['nullable', 'array'],
            'conditions.*.priority' => ['nullable', 'integer', 'min:1'],
            'conditions.*.label' => ['nullable', 'string', 'max:150'],
            'conditions.*.condition_expression' => ['required', 'string', 'max:1000'],
            'conditions.*.override_expression' => ['required', 'string', 'max:2000'],
            'conditions.*.is_active' => ['nullable', 'boolean'],

            'tests' => ['nullable', 'array'],
            'tests.*.name' => ['required', 'string', 'max:150'],
            'tests.*.inputs_json' => ['nullable', 'string', 'max:4000'],
            'tests.*.expected_result' => ['required', 'numeric'],
            'tests.*.tolerance' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
