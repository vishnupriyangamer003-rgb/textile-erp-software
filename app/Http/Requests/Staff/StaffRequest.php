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

namespace App\Http\Requests\Staff;

use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Staff master: uppercase code unique PER COMPANY (exactly like every
 * other master), and an optional login link that must belong to THIS
 * company — a tenant can never attach its staff to another tenant's user.
 */
class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->route('staff');

        return $staff === null || $staff->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        $staff = $this->route('staff');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('staff', 'code')
                    ->where('company_id', $companyId)
                    ->ignore($staff?->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'designation' => ['nullable', 'string', 'max:80'],
            'join_date' => ['nullable', 'date'],
            'default_basic' => ['nullable', 'numeric', 'min:0'],
            'default_allowances' => ['nullable', 'numeric', 'min:0'],
            'bank_account_hint' => ['nullable', 'string', 'max:64'],
            'is_active' => ['sometimes', 'boolean'],
            'user_id' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')->where('company_id', $companyId),
            ],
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
        return ['code' => 'staff code'];
    }

    public function messages(): array
    {
        return [
            'user_id.exists' => 'That login does not belong to this company.',
        ];
    }
}
