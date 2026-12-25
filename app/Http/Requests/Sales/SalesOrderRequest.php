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

namespace App\Http\Requests\Sales;

use App\Models\ProductVariant;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SalesOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $so = $this->route('sales_order');

        return $so === null || $so->company_id === app(CurrentCompany::class)->id();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $so = $this->route('sales_order');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'so_number' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('sales_orders', 'so_number')
                    ->where('company_id', $companyId)
                    ->ignore($so?->id),
            ],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'order_date' => ['required', 'date'],
            'requested_delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'customer_po_no' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.product_variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'items.*.ordered_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.requested_delivery_date' => ['nullable', 'date'],
            'items.*.instructions' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $companyId = app(CurrentCompany::class)->id();
            $items = $this->input('items', []);

            if (! is_array($items)) {
                return;
            }

            foreach ($items as $idx => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $productId = isset($line['product_id']) && $line['product_id'] !== null ? (int) $line['product_id'] : null;
                $variantId = isset($line['product_variant_id']) && $line['product_variant_id'] !== null ? (int) $line['product_variant_id'] : null;

                if ($productId === null || $variantId === null) {
                    continue;
                }

                $variantOk = ProductVariant::query()
                    ->where('id', $variantId)
                    ->where('company_id', $companyId)
                    ->where('product_id', $productId)
                    ->where('is_active', true)
                    ->exists();

                if (! $variantOk) {
                    $validator->errors()->add(
                        "items.{$idx}.product_variant_id",
                        'The selected variant does not belong to the chosen product.',
                    );
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $soNumber = $this->input('so_number');
        if (is_string($soNumber)) {
            $trimmed = strtoupper(trim($soNumber));
            $this->merge(['so_number' => $trimmed === '' ? null : $trimmed]);
        }

        foreach (['branch_id', 'requested_delivery_date', 'customer_po_no', 'notes'] as $nullableKey) {
            if ($this->input($nullableKey) === '') {
                $this->merge([$nullableKey => null]);
            }
        }

        $items = $this->input('items');
        if (is_array($items)) {
            $normalized = [];
            foreach ($items as $key => $line) {
                if (! is_array($line)) {
                    $normalized[$key] = $line;

                    continue;
                }

                foreach (['product_variant_id', 'requested_delivery_date', 'instructions'] as $field) {
                    if (($line[$field] ?? null) === '') {
                        $line[$field] = null;
                    }
                }

                $normalized[$key] = $line;
            }

            $this->merge(['items' => $normalized]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'so_number' => 'SO number',
            'customer_id' => 'customer',
            'branch_id' => 'branch',
            'order_date' => 'order date',
            'requested_delivery_date' => 'requested delivery date',
            'items' => 'line items',
            'items.*.product_id' => 'product',
            'items.*.product_variant_id' => 'variant',
            'items.*.unit_id' => 'unit',
            'items.*.ordered_quantity' => 'ordered quantity',
        ];
    }
}
