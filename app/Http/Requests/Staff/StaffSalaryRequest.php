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
 * One salary row per person per month. The unique key is duplicated here
 * as a friendly validation error so a double-clicked save says "already
 * recorded" instead of exploding on the database. Negative money is
 * refused at both layers (this request and the StaffSalary model).
 */
class StaffSalaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->route('staff');
        $salary = $this->route('salary');

        if ($staff === null || $staff->company_id !== app(CurrentCompany::class)->id()) {
            return false;
        }

        return $salary === null || $salary->staff_id === $staff->id;
    }

    public function rules(): array
    {
        $staff = $this->route('staff');
        $salary = $this->route('salary');

        return [
            'period_ym' => [
                $salary ? 'sometimes' : 'required',
                'required',
                'date_format:Y-m',
                Rule::unique('staff_salaries', 'period_ym')
                    ->where('staff_id', $staff->id)
                    ->ignore($salary?->id),
            ],
            'basic' => ['required', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
            'paid_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'period_ym' => 'payroll period',
            'basic' => 'basic salary',
        ];
    }
}
