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

class DepartmentRequest extends FormRequest
{
    public function rules(): array
    {
        $department = $this->route('department');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'branch_id' => [
                'required', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId),
            ],
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('departments', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($department?->id),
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
        return ['code' => 'department code', 'branch_id' => 'branch'];
    }
}
