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
use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Manual floor entry (PLAN Phase 10, §10.4 `wip.entries.store`): a batch
 * coming ONTO the floor (`inward`) or coming BACK from a previous stage
 * (`return`).
 *
 * Godown and location are annotations of where the material physically
 * came from — they never key the balance (decision D1). The three picker
 * families stay separate: stage (the order's route), department, and
 * godown → location (parent-scoped, doc §2.1).
 */
class WipEntryRequest extends FormRequest
{
    public const TYPE_INWARD = 'inward';

    public const TYPE_RETURN = 'return';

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

        $companyScope = fn (string $table, bool $active = false) => Rule::exists($table, 'id')->where(
            function ($query) use ($companyId, $active) {
                $query->where('company_id', $companyId);

                if ($active) {
                    $query->where('is_active', true);
                }
            },
        );

        return [
            'type' => ['required', 'string', Rule::in([self::TYPE_INWARD, self::TYPE_RETURN])],
            'stage_id' => ['required', 'integer', Rule::in($stageIds)],
            'department_id' => ['nullable', 'integer', $companyScope('departments', true)],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'godown_id' => ['nullable', 'integer', $companyScope('godowns')],
            'location_id' => [
                'nullable',
                'integer',
                // A bin only counts when it belongs to the chosen godown —
                // the dependent dropdown's promise enforced server-side.
                Rule::exists('locations', 'id')->where(function ($query) use ($companyId) {
                    $query->where('company_id', $companyId)->where('is_active', true);

                    if ($this->filled('godown_id')) {
                        $query->where('godown_id', (int) $this->input('godown_id'));
                    }
                }),
            ],
            'reason' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['department_id', 'godown_id', 'location_id', 'reason', 'notes'] as $key) {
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
            'type' => 'entry type',
            'stage_id' => 'stage',
            'department_id' => 'department',
            'quantity' => 'quantity',
            'godown_id' => 'godown',
            'location_id' => 'location',
            'reason' => 'reason',
            'notes' => 'note',
        ];
    }
}
