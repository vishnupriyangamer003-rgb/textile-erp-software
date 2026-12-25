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

namespace App\Http\Requests\Units;

use App\Models\Unit;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a physical package (doc §6.3).
 *
 * The package type must come from the packaging category (roll, bag, bale …)
 * while the stock unit must be a real measurement (m, kg …) — the same split
 * the PackageService enforces, reported as field errors instead of an
 * exception.
 */
class PackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route is already gated by `permission:units.create`; company
        // scoping is enforced by the exists() rules below (a null active
        // company therefore matches nothing and validation simply fails).
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();
        $packagingCategoryId = Unit::query()->whereHas('category', fn ($q) => $q->where('code', 'PKG'))->first()?->unit_category_id;

        return [
            'product_id' => [
                'required', 'integer',
                Rule::exists('products', 'id')->where('company_id', $companyId),
            ],
            'product_variant_id' => [
                'nullable', 'integer',
                Rule::exists('product_variants', 'id')->where('company_id', $companyId),
            ],
            'package_type_id' => [
                'required', 'integer',
                Rule::exists('units', 'id')->where('unit_category_id', $packagingCategoryId),
            ],
            'stock_unit_id' => ['required', 'integer', 'exists:units,id'],
            'quantity_type' => ['required', Rule::in(['standard', 'actual'])],
            'original_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'standard_quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
            'package_code' => [
                'nullable', 'string', 'max:64',
                'regex:/^[A-Za-z0-9_.-]+$/',
                Rule::unique('inventory_packages', 'package_code')->where('company_id', $companyId),
            ],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Stock unit must be a measurement (not a package type), and a standard
     * quantity must be declared when the package claims a standard quantity.
     *
     * @return array<int, string>
     */
    public function after(): array
    {
        return [
            function ($validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $stockUnit = Unit::find($this->input('stock_unit_id'));

                if ($stockUnit !== null && $stockUnit->category?->is_convertible !== true) {
                    $validator->errors()->add(
                        'stock_unit_id',
                        "{$stockUnit->code} is a package type — the stock unit must be a measurement such as m or kg."
                    );
                }

                if ($this->input('quantity_type') === 'standard' && blank($this->input('standard_quantity'))) {
                    $validator->errors()->add('standard_quantity', 'A standard package must declare its standard quantity.');
                }
            },
        ];
    }

    /** @return array<int, string> */
    public function attributes(): array
    {
        return [
            'package_type_id' => 'package type',
            'stock_unit_id' => 'stock unit',
            'original_quantity' => 'quantity',
        ];
    }
}
