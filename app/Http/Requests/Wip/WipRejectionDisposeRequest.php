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

use App\Models\ProductionStageRejection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Dispose a recorded rejection (PLAN Phase 10, §10.4
 * `wip.rejections.dispose`): a REWORKED lot goes back onto the floor —
 * `rework` → `good` at a chosen stage of the same order — and a SCRAPPED
 * lot is confirmed off the floor. A rejected lot has no next step: it
 * stays out of production on purpose, and the service refuses it with a
 * plain-language flash.
 */
class WipRejectionDisposeRequest extends FormRequest
{
    public const ACTION_REWORK_BACK = 'rework_back';

    public const ACTION_CONFIRM_SCRAP = 'confirm_scrap';

    public function authorize(): bool
    {
        return true; // the route already demands permission:wip.update
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rejection = $this->route('production_stage_rejection');

        $stageIds = $rejection instanceof ProductionStageRejection && $rejection->productionOrder !== null
            ? $rejection->productionOrder->stages()->pluck('id')->all()
            : [];

        return [
            'action' => ['required', 'string', Rule::in([self::ACTION_REWORK_BACK, self::ACTION_CONFIRM_SCRAP])],
            // Sending rework back needs the destination stage; confirming
            // scrap does not move anywhere, so it stays optional.
            'target_stage_id' => [
                'required_if:action,'.self::ACTION_REWORK_BACK,
                'nullable',
                'integer',
                Rule::in($stageIds),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['target_stage_id', 'notes'] as $key) {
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
            'action' => 'action',
            'target_stage_id' => 'target stage',
            'notes' => 'note',
        ];
    }
}
