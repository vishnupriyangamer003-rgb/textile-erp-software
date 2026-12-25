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

namespace App\Http\Requests\Organisation;

use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SectionRequest extends FormRequest
{
    public function rules(): array
    {
        $section = $this->route('section');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'department_id' => [
                'required', 'integer',
                Rule::exists('departments', 'id')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('sections', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($section?->id),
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
        return ['code' => 'section code', 'department_id' => 'department'];
    }
}
