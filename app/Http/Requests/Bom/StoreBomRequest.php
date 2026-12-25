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

namespace App\Http\Requests\Bom;

use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBomRequest extends FormRequest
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
        return $this->bomRules() + [
            'code' => [
                'required',
                'string',
                'max:50',
                Rule::unique('bom_headers', 'code')->where('company_id', $this->companyId()),
            ],
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('company_id', $this->companyId()),
            ],
            'product_variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where('company_id', $this->companyId()),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function bomRules(): array
    {
        return [
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where('company_id', $this->companyId()),
            ],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],

            'base_quantity' => ['required', 'numeric', 'min:0.000001'],
            'yield_unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'change_notes' => ['nullable', 'string', 'max:1000'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.component_product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('company_id', $this->companyId()),
            ],
            'items.*.component_variant_id' => ['nullable', 'integer'],
            'items.*.quantity_mode' => ['required', Rule::in(BomItem::MODES)],
            'items.*.fixed_quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.formula_id' => [
                'nullable',
                'integer',
                Rule::exists('formulas', 'id')->where('company_id', $this->companyId()),
            ],
            'items.*.formula_version_id' => [
                'nullable',
                'integer',
                Rule::exists('formula_versions', 'id')->where('company_id', $this->companyId()),
            ],
            'items.*.unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'items.*.wastage_pct' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'items.*.stage_hint' => ['nullable', 'string', 'max:100'],
            'items.*.is_optional' => ['nullable', 'boolean'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],

            'items.*.formula_mappings' => ['nullable', 'array'],
            'items.*.formula_mappings.*.variable_code' => ['required', 'string', 'max:50'],
            'items.*.formula_mappings.*.source_type' => ['required', Rule::in(BomItemFormulaMapping::SOURCES)],
            'items.*.formula_mappings.*.source_attribute_id' => [
                'nullable',
                'integer',
                Rule::exists('product_attributes', 'id')->where('company_id', $this->companyId()),
            ],
            'items.*.formula_mappings.*.constant_value' => ['nullable', 'string', 'max:150'],
            'items.*.formula_mappings.*.unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('is_active', true)],

            'items.*.substitutions' => ['nullable', 'array'],
            'items.*.substitutions.*.substitute_product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('company_id', $this->companyId()),
            ],
            'items.*.substitutions.*.substitute_variant_id' => ['nullable', 'integer'],
            'items.*.substitutions.*.priority' => ['nullable', 'integer', 'min:1'],
            'items.*.substitutions.*.conversion_factor' => ['nullable', 'numeric', 'min:0.000001'],
            'items.*.substitutions.*.unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'items.*.substitutions.*.is_active' => ['nullable', 'boolean'],
            'items.*.substitutions.*.notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function companyId(): ?int
    {
        return app(CurrentCompany::class)->id();
    }
}
