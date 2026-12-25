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

namespace App\Http\Requests\Production;

use App\Models\ProductionOrder;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductionOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already demands permission:production.create and company
        // scoping happens through the exists() rules below (a null active
        // company fails validation instead of 403ing the authz matrix).
        return true;
    }

    /**
     * Shape-only validation: method policy, stage snapshots and sales-line
     * claim semantics are enforced inside ProductionOrderService so the
     * screen and any other caller can never diverge.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        return [
            'order_number' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('production_orders', 'order_number')->where('company_id', $companyId),
            ],
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'product_variant_id' => ['nullable', 'integer'],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            // Explicit choice on screen (clarity rule): the department default
            // is a service-side fallback for callers that omit the method.
            'method' => ['required', 'string', Rule::in(ProductionOrder::METHODS)],
            'planned_quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'stock_unit_id' => [
                'nullable',
                'integer',
                Rule::exists('units', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'bom_version_id' => ['nullable', 'integer'],
            'sales_production_requirement_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:2000'],

            // Order-based output claims (validated again by the service:
            // confirmed sales order, claim <= remaining demand, product match).
            'links' => ['nullable', 'array'],
            'links.*.sales_order_id' => [
                'required',
                'integer',
                Rule::exists('sales_orders', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId),
                ),
            ],
            'links.*.sales_order_item_id' => ['required', 'integer', 'min:1'],
            'links.*.linked_quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $orderNumber = $this->input('order_number');
        if (is_string($orderNumber)) {
            $trimmed = strtoupper(trim($orderNumber));
            $this->merge(['order_number' => $trimmed === '' ? null : $trimmed]);
        }

        foreach (['department_id', 'stock_unit_id', 'bom_version_id', 'sales_production_requirement_id', 'notes', 'product_variant_id'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }

        $links = $this->input('links');
        if (is_array($links)) {
            $normalized = [];
            foreach ($links as $key => $line) {
                if (! is_array($line)) {
                    $normalized[$key] = $line;

                    continue;
                }

                if (($line['linked_quantity'] ?? null) === '') {
                    $line['linked_quantity'] = null;
                }

                $normalized[$key] = $line;
            }

            $this->merge(['links' => $normalized]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'order_number' => 'order number',
            'product_id' => 'product',
            'product_variant_id' => 'variant',
            'department_id' => 'department',
            'method' => 'manufacturing method',
            'planned_quantity' => 'planned quantity',
            'stock_unit_id' => 'stock unit',
            'sales_production_requirement_id' => 'production requirement',
            'links' => 'sales order links',
            'links.*.sales_order_id' => 'sales order',
            'links.*.sales_order_item_id' => 'sales order line',
            'links.*.linked_quantity' => 'linked quantity',
        ];
    }
}
