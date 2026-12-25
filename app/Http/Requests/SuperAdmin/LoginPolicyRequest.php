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

use App\Models\SuperAdmin\XLoginPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 26.4 — save one company's login & session policy from card 7 of the
 * control panel.
 *
 * The ranges come straight from `XLoginPolicy::CLAMPS`, so the screen, the
 * service and the database can never disagree about what is legal. Checkboxes
 * post a hidden `0` first (same trick as `allow_crud`), so an untouched box is
 * an explicit `false` rather than a missing key.
 */
class LoginPolicyRequest extends FormRequest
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
        return [
            'password_min_length' => $this->range('password_min_length', required: true),
            'password_expiry_days' => $this->range('password_expiry_days'),
            'lockout_attempts' => $this->range('lockout_attempts', required: true),
            'lockout_minutes' => $this->range('lockout_minutes', required: true),
            'session_minutes' => $this->range('session_minutes', required: true),
            'allow_remember_me' => ['nullable', 'boolean'],
            'require_change_on_first_login' => ['nullable', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function range(string $key, bool $required = false): array
    {
        [$min, $max] = XLoginPolicy::CLAMPS[$key];

        return [
            $required ? 'required' : 'nullable',
            'integer',
            "min:{$min}",
            "max:{$max}",
        ];
    }
}
