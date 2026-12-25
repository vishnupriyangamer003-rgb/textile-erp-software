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

namespace App\Http\Requests\Masters;

use App\Support\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation for the two party masters (supplier = customer shape).
 * `code` is uppercase and unique **per company**; contact fields are optional
 * but format-checked when present.
 */
abstract class PartyRequest extends FormRequest
{
    /** Table the unique-code rule runs against ('suppliers' | 'customers'). */
    abstract protected function table(): string;

    public function rules(): array
    {
        $party = $this->route('supplier') ?? $this->route('customer');
        $companyId = app(CurrentCompany::class)->id();

        return [
            'code' => [
                'required', 'string', 'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique($this->table(), 'code')
                    ->where('company_id', $companyId)
                    ->ignore($party?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'],
            'pincode' => ['nullable', 'string', 'max:16'],
            'country' => ['nullable', 'string', 'max:80'],
            'tax_number' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'code' => 'code',
            'contact_person' => 'contact person',
            'tax_number' => 'tax number',
        ];
    }
}
