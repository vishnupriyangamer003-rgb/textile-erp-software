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
use App\Models\ProductionOrderStage;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Partial stage → stage / department → department move (PLAN Phase 10,
 * doc 12.4 "the partial move").
 *
 * The stage selects are scoped to THIS order's snapshotted stages — the
 * stage list is the order's route, never the global master — and the
 * "two different positions" rule runs here so an operator never learns
 * it from a failed posting. Over-transfer itself is refused atomically
 * by `WipPostingService::transfer()` under the row lock (nothing written).
 */
class WipTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route already demands permission:wip.create; company scoping
        // happens through the stage-id rules below.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $stageIds = $this->orderStageIds();

        return [
            'from_stage_id' => ['required', 'integer', Rule::in($stageIds)],
            'to_stage_id' => ['required', 'integer', Rule::in($stageIds)],
            'from_department_id' => ['nullable', 'integer', $this->departmentRule()],
            'to_department_id' => ['nullable', 'integer', $this->departmentRule()],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $fromId = $this->input('from_stage_id');
            $toId = $this->input('to_stage_id');

            if ($fromId === null || $toId === null || (int) $fromId !== (int) $toId) {
                return;
            }

            // Same stage chosen: the departments must still differ, else the
            // move would start and end at one position.
            $stage = ProductionOrderStage::query()->find((int) $fromId);
            $fromDepartment = $this->input('from_department_id') ?: $stage?->department_id;
            $toDepartment = $this->input('to_department_id') ?: $stage?->department_id;

            if ($fromDepartment == $toDepartment) {
                $validator->errors()->add(
                    'to_stage_id',
                    'Pick a different stage or department — a move needs two different positions.',
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        foreach (['from_department_id', 'to_department_id', 'notes'] as $key) {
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
            'from_stage_id' => 'from stage',
            'to_stage_id' => 'to stage',
            'from_department_id' => 'from department',
            'to_department_id' => 'to department',
            'quantity' => 'quantity',
            'notes' => 'note',
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function orderStageIds(): array
    {
        $order = $this->route('production_order');

        return $order instanceof ProductionOrder
            ? $order->stages()->pluck('id')->all()
            : [];
    }

    /**
     * @return Exists
     */
    private function departmentRule()
    {
        $companyId = app(CurrentCompany::class)->id();

        return Rule::exists('departments', 'id')->where(
            fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
        );
    }
}
