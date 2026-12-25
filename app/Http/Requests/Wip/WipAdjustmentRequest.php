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
use App\Models\ProductionStageEntry;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Signed balance correction (PLAN Phase 10, §10.4 `wip.adjustments.store`).
 *
 * The reason is MANDATORY at the request layer, not just in the service:
 * every correction lands as a new immutable ledger row (I4) and the ledger
 * must explain itself. The delta may never round to zero.
 */
class WipAdjustmentRequest extends FormRequest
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
            'department_id' => [
                'nullable',
                'integer',
                Rule::exists('departments', 'id')->where(
                    fn ($query) => $query->where('company_id', $companyId)->where('is_active', true),
                ),
            ],
            'bucket' => ['required', 'string', Rule::in(ProductionStageEntry::BUCKETS)],
            'delta' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $delta = $this->input('delta');

            if (is_numeric($delta) && round((float) $delta, 6) === 0.0) {
                $validator->errors()->add(
                    'delta',
                    'An adjustment must change the quantity (+ found / − missing) — it may not round to zero.',
                );
            }
        });
    }

    protected function prepareForValidation(): void
    {
        foreach (['department_id', 'reason', 'notes'] as $key) {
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
            'department_id' => 'department',
            'bucket' => 'bucket',
            'delta' => 'quantity change',
            'reason' => 'reason',
            'notes' => 'note',
        ];
    }
}
