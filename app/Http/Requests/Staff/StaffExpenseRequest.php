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

/** A spend against a person: positive amount, dated, categorised. */
class StaffExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $staff = $this->route('staff');

        return $staff !== null && $staff->company_id === app(CurrentCompany::class)->id();
    }

    public function rules(): array
    {
        return [
            'spent_on' => ['required', 'date'],
            'category' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
