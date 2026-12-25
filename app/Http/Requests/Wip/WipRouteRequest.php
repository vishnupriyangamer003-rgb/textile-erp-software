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

namespace App\Http\Requests\Wip;

use App\Models\ProductionRoute;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Route master shape (PLAN Phase 10, doc 12.1 "configurable by product
 * type, product, variant or process").
 *
 * `applies_to` decides WHICH scope fields matter; the ones that do are
 * required, the rest are nulled out on save so `RouteResolver`'s ladder
 * never matches a stale scope column.
 */
class WipRouteRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already demands permission:wip.create / wip.update and
        // company scoping happens through the exists() rules below (a null
        // active company fails validation instead of 403ing the authz matrix).
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();
        $route = $this->route('production_route');
        $routeId = $route instanceof ProductionRoute ? $route->id : null;

        $companyScope = fn ($table) => Rule::exists($table, 'id')->where(
            fn ($query) => $query->where('company_id', $companyId),
        );

        return [
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('production_routes', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($routeId),
            ],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'applies_to' => ['required', 'string', Rule::in(ProductionRoute::APPLIES_IN_ORDER)],

            'product_type_id' => ['nullable', 'integer', $companyScope('product_types'), 'required_if:applies_to,'.ProductionRoute::APPLIES_PRODUCT_TYPE],
            'product_id' => ['nullable', 'integer', $companyScope('products'), 'required_if:applies_to,'.ProductionRoute::APPLIES_PRODUCT],
            'product_variant_id' => ['nullable', 'integer', $companyScope('product_variants'), 'required_if:applies_to,'.ProductionRoute::APPLIES_VARIANT],
            'department_id' => ['nullable', 'integer', $companyScope('departments'), 'required_if:applies_to,'.ProductionRoute::APPLIES_PROCESS],

            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('code');
        if (is_string($code)) {
            $trimmed = strtoupper(trim($code));
            $this->merge(['code' => $trimmed]);
        }

        foreach (['description', 'product_type_id', 'product_id', 'product_variant_id', 'department_id'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /**
     * Scope columns that do not apply to the chosen `applies_to` are
     * dropped, so the resolution ladder only ever sees relevant criteria.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalized(array $data): array
    {
        $scopeColumns = match ($data['applies_to'] ?? null) {
            ProductionRoute::APPLIES_PRODUCT_TYPE => ['product_id', 'product_variant_id', 'department_id'],
            ProductionRoute::APPLIES_PRODUCT => ['product_type_id', 'product_variant_id', 'department_id'],
            ProductionRoute::APPLIES_VARIANT => ['product_type_id', 'product_id', 'department_id'],
            ProductionRoute::APPLIES_PROCESS => ['product_type_id', 'product_id', 'product_variant_id'],
            default => ['product_type_id', 'product_id', 'product_variant_id', 'department_id'],
        };

        foreach ($scopeColumns as $column) {
            $data[$column] = null;
        }

        $data['is_default'] = (bool) ($data['is_default'] ?? false);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'route code',
            'name' => 'route name',
            'applies_to' => 'applies to',
            'product_type_id' => 'product type',
            'product_id' => 'product',
            'product_variant_id' => 'variant',
            'department_id' => 'process department',
            'is_default' => 'default route',
            'is_active' => 'active',
        ];
    }
}
