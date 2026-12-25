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

use App\Models\ProductionOrder;
use App\Models\ProductionStageAssignment;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Hand one order stage to a team / operator (PLAN Phase 10, §10.4
 * `wip.assignments.store`): ONE live assignment per order stage (the
 * unique `production_order_stage_id` makes re-handover an update, never a
 * second row) moving pending → in_progress → blocked → completed. The
 * stage pick is scoped to this order's route; assignee and team to this
 * company.
 */
class WipAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route already demands permission:wip.update
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $companyId = app(CurrentCompany::class)->id();

        $stageIds = $this->route('production_order') instanceof ProductionOrder
            ? $this->route('production_order')->stages()->pluck('id')->all()
            : [];

        return [
            'stage_id' => ['required', 'integer', Rule::in($stageIds)],
            'status' => ['required', 'string', Rule::in(ProductionStageAssignment::STATUSES)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where(
                fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
            )],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where(
                fn ($query) => $query->where('company_id', $companyId),
            )],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['department_id', 'assigned_to', 'notes'] as $key) {
            if ($this->input($key) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'stage_id' => 'stage',
            'status' => 'status',
            'department_id' => 'team',
            'assigned_to' => 'assignee',
            'notes' => 'note',
        ];
    }
}
