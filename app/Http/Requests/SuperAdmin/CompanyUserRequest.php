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

namespace App\Http\Requests\SuperAdmin;

use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\PasswordPolicyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Phase 25.2 — create / edit one of a company's logins from the Super-Admin
 * "Company Logins & Access" centre.
 *
 * `role` and `password` only exist on CREATE (route `user` is null); the edit
 * form posts name + email + reason only. `super-admin` is refused by the `in`
 * rule with an explanatory message — same guard as StaffController::assignRole.
 */
class CompanyUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->route('user');
        $isCreate = $user === null;

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required', 'string', 'email', 'max:191',
                Rule::unique('users', 'email')->ignore($user?->id),
            ],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];

        if ($isCreate) {
            $min = PasswordPolicyService::minLength($this->route('company')?->id);
            $rules['password'] = ['required', 'string', 'min:'.$min, 'max:200'];
            $rules['role'] = ['required', 'string', Rule::in(CompanyUserControlService::ASSIGNABLE_ROLES)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $min = PasswordPolicyService::minLength($this->route('company')?->id);

        return [
            'email.unique' => 'That email already belongs to another login — open it instead of creating a second one.',
            'role.in' => 'Choose viewer, operator, manager or admin. Super-Admin is granted only by the platform administrator.',
            'password.min' => "The temporary password must be at least {$min} characters.",
        ];
    }
}
