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

use App\Models\Unit;
use App\Models\UnitCategory;
use App\Support\Units\UnitConverter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Define a conversion relationship (doc §6.2).
 *
 * A relationship may only exist INSIDE one convertible category (kg↔g yes,
 * kg↔m never) and must carry a positive factor; the controller writes both
 * directions so a single definition makes the pair usable either way.
 */
class ConversionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'from_unit_id' => ['required', 'integer', 'exists:units,id'],
            'to_unit_id' => ['required', 'integer', 'exists:units,id'],
            'factor' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
        ];
    }

    /**
     * Dimension guard, refused as a validation error (a 302 with a message the
     * operator can act on), mirroring {@see UnitConverter}.
     *
     * @return array<int, string>
     */
    public function after(): array
    {
        return [
            function ($validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $from = Unit::find($this->input('from_unit_id'));
                $to = Unit::find($this->input('to_unit_id'));

                if ($from === null || $to === null) {
                    return;
                }

                if ($from->id === $to->id) {
                    $validator->errors()->add('to_unit_id', 'A unit cannot be related to itself.');

                    return;
                }

                if ($from->unit_category_id !== $to->unit_category_id) {
                    $validator->errors()->add(
                        'to_unit_id',
                        "{$from->code} and {$to->code} measure different dimensions — a relationship only exists inside one category."
                    );

                    return;
                }

                $category = UnitCategory::find($from->unit_category_id);

                if ($category?->is_convertible === false) {
                    $validator->errors()->add(
                        'from_unit_id',
                        'Package types carry product configuration — they are never converted by a catalogue factor.'
                    );
                }
            },
        ];
    }

    /** @return array<int, string> */
    public function attributes(): array
    {
        return ['from_unit_id' => 'from unit', 'to_unit_id' => 'to unit'];
    }
}
