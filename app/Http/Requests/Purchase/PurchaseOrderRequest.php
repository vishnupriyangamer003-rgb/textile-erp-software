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

namespace App\Http\Requests\Purchase;

use App\Models\Location;
use App\Models\ProductVariant;
use App\Models\PurchaseOrderItem;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $po = $this->route('purchase_order');

        return $po === null || $po->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $po = $this->route('purchase_order');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'po_number' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('purchase_orders', 'po_number')
                    ->where('company_id', $companyId)
                    ->ignore($po?->id),
            ],
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')->where(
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
            'expected_date' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.item_classification' => ['required', 'string', Rule::in(PurchaseOrderItem::CLASSIFICATIONS)],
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
            'items.*.expected_date' => ['nullable', 'date'],
            'items.*.target_godown_id' => [
                'nullable',
                'integer',
                Rule::exists('godowns', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.target_location_id' => [
                'nullable',
                'integer',
                Rule::exists('locations', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.target_department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.specifications' => ['nullable', 'string', 'max:500'],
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

                if ($productId !== null && $variantId !== null) {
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

                $godownId = isset($line['target_godown_id']) && $line['target_godown_id'] !== null ? (int) $line['target_godown_id'] : null;
                $locationId = isset($line['target_location_id']) && $line['target_location_id'] !== null ? (int) $line['target_location_id'] : null;

                if ($locationId !== null) {
                    if ($godownId === null) {
                        $validator->errors()->add(
                            "items.{$idx}.target_location_id",
                            'A target location requires a target godown.',
                        );
                    } else {
                        $locationOk = Location::query()
                            ->where('id', $locationId)
                            ->where('company_id', $companyId)
                            ->where('godown_id', $godownId)
                            ->where('is_active', true)
                            ->exists();

                        if (! $locationOk) {
                            $validator->errors()->add(
                                "items.{$idx}.target_location_id",
                                'The selected target location does not belong to the chosen target godown.',
                            );
                        }
                    }
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $poNumber = $this->input('po_number');
        if (is_string($poNumber)) {
            $trimmed = strtoupper(trim($poNumber));
            $this->merge(['po_number' => $trimmed === '' ? null : $trimmed]);
        }

        foreach (['branch_id', 'expected_date', 'reference', 'notes'] as $nullableKey) {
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

                foreach (['product_variant_id', 'expected_date', 'target_godown_id', 'target_location_id', 'target_department_id', 'specifications'] as $field) {
                    if (($line[$field] ?? null) === '') {
                        $line[$field] = null;
                    }
                }

                $normalized[$key] = $line;
            }

            $this->merge(['items' => $normalized]);
        }
    }

    public function attributes(): array
    {
        return [
            'po_number' => 'PO number',
            'supplier_id' => 'supplier',
            'branch_id' => 'branch',
            'order_date' => 'order date',
            'expected_date' => 'expected date',
            'items' => 'line items',
            'items.*.item_classification' => 'classification',
            'items.*.product_id' => 'product',
            'items.*.product_variant_id' => 'variant',
            'items.*.unit_id' => 'unit',
            'items.*.ordered_quantity' => 'ordered quantity',
            'items.*.target_godown_id' => 'target godown',
            'items.*.target_location_id' => 'target location',
            'items.*.target_department_id' => 'target department',
        ];
    }
}
