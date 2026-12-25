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

namespace App\Http\Requests\Inventory;

use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Company-scoped godown master: uppercase code unique PER COMPANY, exactly
 * like every other master (doc §7 "godowns & locations").
 */
class GodownRequest extends FormRequest
{
    public function authorize(): bool
    {
        $godown = $this->route('godown');

        return $godown === null || $godown->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $godown = $this->route('godown');

        return [
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('godowns', 'code')
                    ->where('company_id', app(CurrentCompany::class)->id())
                    ->ignore($godown?->id),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    public function attributes(): array
    {
        return ['code' => 'godown code'];
    }
}
