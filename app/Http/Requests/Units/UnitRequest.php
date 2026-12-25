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

namespace App\Http\Requests\Units;

use App\Models\UnitCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / update a unit of the GLOBAL catalogue (doc §6.1) — unit codes are
 * unique installation-wide, never per company, because every tenant shares the
 * same measurement vocabulary.
 */
class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission middleware already gated the route
    }

    public function rules(): array
    {
        $unit = $this->route('unit');

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:16',
                'regex:/^[A-Z0-9_.\/-]+$/',
                Rule::unique('units', 'code')->ignore($unit?->id),
            ],
            'symbol' => ['nullable', 'string', 'max:16'],
            'unit_category_id' => ['required', 'integer', Rule::exists('unit_categories', 'id')],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /**
     * The category drives every conversion guard, so a "packaging" category
     * must never be editable into a measurement family behind our back.
     *
     * @return array<int, string>
     */
    public function attributes(): array
    {
        return ['code' => 'unit code', 'unit_category_id' => 'unit category'];
    }

    /** @return array<int, UnitCategory> */
    public static function categories(): array
    {
        return UnitCategory::orderBy('sort_order')->get()->all();
    }
}
