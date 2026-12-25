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

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SuperAdmin\PasswordPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     *
     * Phase 26.3 — the rules come from PasswordPolicyService so the company's
     * configured minimum applies here exactly as it does on the Super-Admin
     * create/reset screens and the forced-change screen. Saving also stamps
     * `password_changed_at` (the expiry clock) and clears the forced-change
     * flag, which is what lets the login out of the EnforceLoginPolicy gate.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => PasswordPolicyService::rulesFor($user->company_id, 255, confirmed: true),
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ])->save();

        return back()->with('status', 'password-updated');
    }
}
