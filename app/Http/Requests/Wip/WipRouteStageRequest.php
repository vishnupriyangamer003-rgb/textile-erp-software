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
use App\Models\ProductionRouteStage;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Inline stage row on a route (PLAN Phase 10, doc 12.1).
 *
 * Two structural rules make the sequence safe by construction:
 *  - a stage may appear on ONE route row only (`prs_route_stage_uniq`) and
 *    occupy ONE position (`prs_route_sort_uniq`) — both validated here so a
 *    duplicate never surfaces as a database error,
 *  - a dependency may only point at an EARLIER row of the same route, which
 *    keeps the dependency graph acyclic by construction.
 */
class WipRouteStageRequest extends FormRequest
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
        $route = $this->route('production_route');
        $routeId = $route instanceof ProductionRoute ? $route->id : null;
        $row = $this->route('production_route_stage');
        $rowId = $row instanceof ProductionRouteStage ? $row->id : null;

        return [
            'production_stage_id' => [
                'required',
                'integer',
                Rule::exists('production_stages', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
                Rule::unique('production_route_stages', 'production_stage_id')
                    ->where('production_route_id', $routeId)
                    ->ignore($rowId),
            ],
            'sort_order' => [
                'required',
                'integer',
                'min:0',
                'max:1000',
                Rule::unique('production_route_stages', 'sort_order')
                    ->where('production_route_id', $routeId)
                    ->ignore($rowId),
            ],
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'depends_on_route_stage_id' => [
                'nullable',
                'integer',
                Rule::exists('production_route_stages', 'id')->where('production_route_id', $routeId),
            ],
            'work_instructions' => ['nullable', 'string', 'max:500'],
            'quality_checkpoint' => ['nullable', 'string', 'max:100'],
            'input_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'output_unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('is_active', true)],
            'allows_partial' => ['nullable', 'boolean'],
            'allows_rework' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $dependsOnId = $this->input('depends_on_route_stage_id');
            $sortOrder = $this->input('sort_order');

            if ($dependsOnId === null || $dependsOnId === '' || $sortOrder === null || $sortOrder === '') {
                return;
            }

            $dependency = ProductionRouteStage::query()->find((int) $dependsOnId);

            if ($dependency !== null && (int) $dependency->sort_order >= (int) $sortOrder) {
                $validator->errors()->add(
                    'depends_on_route_stage_id',
                    'A dependency must point at an EARLIER stage in the sequence — this one sits at or after this row.',
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        foreach (['department_id', 'depends_on_route_stage_id', 'work_instructions', 'quality_checkpoint', 'input_unit_id', 'output_unit_id'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalized(array $data): array
    {
        $data['allows_partial'] = (bool) ($data['allows_partial'] ?? true);
        $data['allows_rework'] = (bool) ($data['allows_rework'] ?? true);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'production_stage_id' => 'stage',
            'sort_order' => 'sort order',
            'department_id' => 'department',
            'depends_on_route_stage_id' => 'dependency',
            'work_instructions' => 'work instructions',
            'quality_checkpoint' => 'quality checkpoint',
            'input_unit_id' => 'input unit label',
            'output_unit_id' => 'output unit label',
            'allows_partial' => 'partial completion',
            'allows_rework' => 'rework',
            'is_active' => 'active',
        ];
    }
}
