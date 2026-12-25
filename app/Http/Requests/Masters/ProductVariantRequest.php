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

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\CurrentCompany;
use App\Support\Masters\VariantEngine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Manual variant creation & inline variant editing (PLAN Phase 2 task 2.6).
 *
 * Enforces per-company SKU and barcode uniqueness plus per-product
 * combination uniqueness (`combo_hash`) so manual variants obey the exact same
 * identity invariants as VariantEngine::sync().
 */
class ProductVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $companyId = app(CurrentCompany::class)->id();
        $product = $this->route('product');
        $variant = $this->route('variant');

        if ($product !== null && $product->company_id !== $companyId) {
            return false;
        }

        if ($variant !== null && $variant->company_id !== $companyId) {
            return false;
        }

        return true;
    }

    public function rules(): array
    {
        /** @var ProductVariant|null $variant */
        $variant = $this->route('variant');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'sku' => [
                'required', 'string', 'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('product_variants', 'sku')
                    ->where('company_id', $companyId)
                    ->ignore($variant?->id),
            ],
            'barcode' => [
                'nullable', 'string', 'max:64',
                Rule::unique('product_variants', 'barcode')
                    ->where('company_id', $companyId)
                    ->ignore($variant?->id),
            ],
            'name' => [$variant !== null ? 'required' : 'nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'axes' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var ProductVariant|null $variant */
            $variant = $this->route('variant');

            if ($variant !== null) {
                return;
            }

            /** @var Product|null $product */
            $product = $this->route('product');

            if ($product === null) {
                return;
            }

            $engine = app(VariantEngine::class);
            $axes = $engine->axes($product);

            if ($axes->isEmpty()) {
                $name = trim((string) $this->input('name'));

                if ($name === '') {
                    $validator->errors()->add('name', 'Variant name is required when no variant axes are configured.');

                    return;
                }

                $comboHash = sha1('manual|'.mb_strtolower($name));

                if ($product->variants()->where('combo_hash', $comboHash)->exists()) {
                    $validator->errors()->add('name', 'A manual variant with this name already exists for this product.');
                }

                return;
            }

            $combination = [];
            $allValid = true;

            foreach ($axes as $axis) {
                $selected = $this->input("axes.{$axis->id}");
                $allowed = $axis->options->pluck('value')->all();

                if (! is_string($selected) || $selected === '' || ! in_array($selected, $allowed, true)) {
                    $validator->errors()->add("axes.{$axis->id}", "Select a valid {$axis->name} option.");
                    $allValid = false;

                    continue;
                }

                $combination[$axis->id] = [
                    'code' => $axis->code,
                    'value' => $selected,
                ];
            }

            if ($allValid) {
                $comboHash = $engine->hash($combination);

                if ($product->variants()->where('combo_hash', $comboHash)->exists()) {
                    $validator->errors()->add('axes', 'This variant combination already exists for this product.');
                }
            }
        });
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('sku'))) {
            $this->merge(['sku' => strtoupper(trim($this->input('sku')))]);
        }

        if ($this->input('barcode') === '') {
            $this->merge(['barcode' => null]);
        }

        if ($this->input('description') === '') {
            $this->merge(['description' => null]);
        }
    }

    public function attributes(): array
    {
        return [
            'sku' => 'SKU',
            'barcode' => 'barcode',
            'name' => 'variant name',
        ];
    }
}
