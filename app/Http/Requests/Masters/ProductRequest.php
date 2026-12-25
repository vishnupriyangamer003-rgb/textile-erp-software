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

namespace App\Http\Requests\Masters;

use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product === null || $product->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $companyId = app(CurrentCompany::class)->id();
        $productTypeId = $this->input('product_type_id');
        $productControls = app(SuperAdminControlResolver::class)->productControlsFor($companyId);
        $skuPrefix = $productControls['sku_prefix'] ?? null;

        $codeRules = [
            'required', 'string', 'max:64',
            'regex:/^[A-Z0-9_-]+$/',
            Rule::unique('products', 'code')
                ->where('company_id', $companyId)
                ->ignore($product?->id),
        ];

        if (is_string($skuPrefix) && $skuPrefix !== '') {
            $codeRules[] = 'starts_with:'.strtoupper($skuPrefix);
        }

        return [
            'product_type_id' => [
                'required', 'integer',
                Rule::exists('product_types', 'id')->where('company_id', $companyId),
            ],
            'category_id' => [
                $productControls['require_category'] ? 'required' : 'nullable',
                'integer',
                Rule::exists('categories', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)
                        ->where('product_type_id', $productTypeId),
                ),
            ],
            'name' => ['required', 'string', 'max:150'],
            'code' => $codeRules,
            'barcode' => [
                $productControls['require_barcode'] ? 'required' : 'nullable',
                'string', 'max:64',
                Rule::unique('products', 'barcode')
                    ->where('company_id', $companyId)
                    ->ignore($product?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'default_godown_id' => [
                'nullable', 'integer',
                Rule::exists('godowns', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'default_location_id' => [
                'nullable', 'integer',
                Rule::exists('locations', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)
                        ->where('godown_id', $this->input('default_godown_id'))
                        ->where('is_active', true),
                ),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }

        if ($this->input('barcode') === '') {
            $this->merge(['barcode' => null]);
        }

        if ($this->input('category_id') === '') {
            $this->merge(['category_id' => null]);
        }

        if ($this->input('default_godown_id') === '') {
            $this->merge(['default_godown_id' => null]);
        }

        if ($this->input('default_location_id') === '') {
            $this->merge(['default_location_id' => null]);
        }
    }

    public function attributes(): array
    {
        return [
            'code' => 'product code',
            'product_type_id' => 'product type',
            'category_id' => 'category',
            'default_godown_id' => 'default godown',
            'default_location_id' => 'default location',
        ];
    }
}
