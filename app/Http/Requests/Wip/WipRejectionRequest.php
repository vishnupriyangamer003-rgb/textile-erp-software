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
use App\Models\ProductionStageRejection;
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Record a rejected / reworked / scrapped lot (PLAN Phase 10, §10.4
 * `wip.rejections.store`): the stage pick comes from THIS order's route
 * only, the disposition moves the quantity out of good WIP into its own
 * bucket, and the reason is mandatory — a quality decision without a
 * reason is not a decision (doc §12.4 "rejections tracked independently
 * from good WIP").
 */
class WipRejectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route already demands permission:wip.create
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
            'disposition' => ['required', 'string', Rule::in(ProductionStageRejection::DISPOSITIONS)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:500'],
            // Optional link to a Phase 6 inspection: supplementary only —
            // the lot's own quantity/reason/decision live on the rejection
            // row (nullOnDelete on the FK).
            'inspection_id' => ['nullable', 'integer', Rule::exists('inspections', 'id')->where(
                fn ($query) => $query->where('company_id', $companyId),
            )],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['inspection_id', 'notes'] as $key) {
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
            'disposition' => 'decision',
            'quantity' => 'quantity',
            'reason' => 'reason',
            'inspection_id' => 'inspection',
            'notes' => 'note',
        ];
    }
}
