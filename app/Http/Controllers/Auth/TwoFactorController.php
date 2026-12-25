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
use App\Models\User;
use App\Support\Auth\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class TwoFactorController extends Controller
{
    public function __construct(private readonly TotpService $totp) {}

    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $this->totp->generateSecret();

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_confirmed_at' => null,
        ])->save();

        return back()->with('status', 'two-factor-pending');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();

        if (! $user->two_factor_secret) {
            return back()->with('error', 'Enable 2FA first.');
        }

        $secret = Crypt::decryptString($user->two_factor_secret);
        if (! $this->totp->verify($secret, (string) $request->string('code'))) {
            return back()->withErrors(['code' => 'Invalid 6-digit authenticator code.']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return back()->with('success', 'Two-factor authentication is now enabled.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return back()->with('success', 'Two-factor authentication disabled.');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('2fa.user_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verifyChallenge(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']]);

        $userId = $request->session()->get('2fa.user_id');
        if (! $userId) {
            return redirect()->route('login');
        }

        $user = User::query()->find($userId);
        if (! $user || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget(['2fa.user_id', '2fa.remember']);

            return redirect()->route('login');
        }

        $secret = Crypt::decryptString($user->two_factor_secret);
        if (! $this->totp->verify($secret, (string) $request->string('code'))) {
            return back()->withErrors(['code' => 'The two-factor authentication code is invalid.']);
        }

        $remember = (bool) $request->session()->pull('2fa.remember', false);
        $request->session()->forget('2fa.user_id');

        Auth::login($user, $remember);

        $vault = $request->session()->get('erp_auth_vault', []);
        $vault[$user->id] = [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username ?: $user->email,
            'role' => optional($user->getRoleNames())->first() ?: 'user',
        ];
        $request->session()->put('erp_auth_vault', $vault);
        $request->session()->regenerate();
        $request->session()->flash('erp_bind_tab_user', (string) $user->id);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
