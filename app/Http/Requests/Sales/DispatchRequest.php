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

use App\Models\Location;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DispatchRequest extends FormRequest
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
            'sales_order_id' => [
                'required',
                'integer',
                Rule::exists('sales_orders', 'id')->where('company_id', $companyId),
            ],
            'dispatch_number' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('dispatches', 'dispatch_number')->where('company_id', $companyId),
            ],
            'branch_id' => [
                'nullable',
                'integer',
                Rule::exists('branches', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'customer_id' => [
                'nullable',
                'integer',
                Rule::exists('customers', 'id')->where('company_id', $companyId),
            ],
            'dispatch_date' => ['required', 'date'],
            'delivery_reference' => ['nullable', 'string', 'max:100'],
            'vehicle_no' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_order_item_id' => ['required', 'integer'],
            'items.*.unit_id' => [
                'required',
                'integer',
                Rule::exists('units', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'items.*.dispatched_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'items.*.godown_id' => [
                'required',
                'integer',
                Rule::exists('godowns', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.location_id' => [
                'nullable',
                'integer',
                Rule::exists('locations', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'items.*.sales_allocation_id' => ['nullable', 'integer'],
            'items.*.inventory_package_id' => ['nullable', 'integer'],
            'items.*.note' => ['nullable', 'string', 'max:500'],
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

                $godownId = isset($line['godown_id']) && $line['godown_id'] !== null ? (int) $line['godown_id'] : null;
                $locationId = isset($line['location_id']) && $line['location_id'] !== null ? (int) $line['location_id'] : null;

                if ($locationId === null) {
                    continue;
                }

                $locationOk = $godownId !== null && Location::query()
                    ->where('id', $locationId)
                    ->where('company_id', $companyId)
                    ->where('godown_id', $godownId)
                    ->where('is_active', true)
                    ->exists();

                if (! $locationOk) {
                    $validator->errors()->add(
                        "items.{$idx}.location_id",
                        'The selected location does not belong to the chosen godown.',
                    );
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $number = $this->input('dispatch_number');
        if (is_string($number)) {
            $trimmed = strtoupper(trim($number));
            $this->merge(['dispatch_number' => $trimmed === '' ? null : $trimmed]);
        }

        foreach (['branch_id', 'delivery_reference', 'vehicle_no', 'notes'] as $nullableKey) {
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

                foreach (['location_id', 'sales_allocation_id', 'inventory_package_id', 'note'] as $field) {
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
            'sales_order_id' => 'sales order',
            'dispatch_number' => 'dispatch number',
            'dispatch_date' => 'dispatch date',
            'items' => 'dispatch lines',
            'items.*.sales_order_item_id' => 'sales order line',
            'items.*.unit_id' => 'unit',
            'items.*.dispatched_quantity' => 'dispatched quantity',
            'items.*.godown_id' => 'godown',
            'items.*.location_id' => 'location',
        ];
    }
}
