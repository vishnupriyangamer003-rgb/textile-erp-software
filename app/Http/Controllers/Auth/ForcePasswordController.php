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
use Illuminate\View\View;

/**
 * Phase 26.3 — the forced password-change screen.
 *
 * Reached only through EnforceLoginPolicy: while a login must change its
 * password every other route redirects here, and this controller is the one
 * place that clears the obligation (flag, first-login policy and expiry all at
 * once) by saving a new password.
 */
class ForcePasswordController extends Controller
{
    /**
     * Show the screen with a plain-English reason and the company's rules.
     */
    public function show(Request $request): View
    {
        $user = $request->user();
        $policy = PasswordPolicyService::policy($user?->company_id);

        return view('auth.force-password', [
            'policy' => $policy,
            'reason' => $this->reason($user, $policy),
        ]);
    }

    /**
     * Save the new password and let the user carry on.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 403, 'Please sign in first.');

        $validated = $request->validate([
            'password' => PasswordPolicyService::rulesFor($user->company_id, 255, confirmed: true),
        ], [
            'password.confirmed' => 'The two passwords do not match — type your new password twice.',
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'password_changed_at' => now(),
            'must_change_password' => false,
        ])->save();

        return redirect()->intended(route('dashboard', absolute: false))
            ->with('success', 'Your new password has been saved — you are all set.');
    }

    /**
     * Why is this login being asked to change its password?
     *
     * @param  array<string, int|bool|null>  $policy
     */
    private function reason(?object $user, array $policy): string
    {
        if ($user === null) {
            return 'Please choose a new password to continue.';
        }

        if ((bool) $user->must_change_password) {
            return 'Your password must be changed before you can continue — it was set by the platform administrator or flagged for a change.';
        }

        if ((bool) ($policy['require_change_on_first_login'] ?? false) && $user->password_changed_at === null) {
            return 'This is your first sign-in, so please choose a password of your own.';
        }

        if (PasswordPolicyService::isExpired($user)) {
            $days = PasswordPolicyService::expiryDays($user->company_id);

            return "Your password is older than {$days} days and must be renewed.";
        }

        return 'Please choose a new password to continue.';
    }
}
