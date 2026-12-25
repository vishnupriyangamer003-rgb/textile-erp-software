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
use App\Http\Requests\Auth\LoginRequest;
use App\Support\Auth\LoginChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperAdminSessionController extends Controller
{
    public function create(Request $request, LoginChallengeService $challenges): View|RedirectResponse
    {
        if ($request->user()?->hasRole('super-admin')) {
            return redirect()->route('superadmin.index');
        }

        return view('auth.super-admin-login', [
            'activeMillUser' => $request->user(),
            'loginChallenge' => $challenges->issueTimer($request, LoginChallengeService::PORTAL_SUPERADMIN),
        ]);
    }

    public function store(LoginRequest $request, LoginChallengeService $challenges): RedirectResponse
    {
        $challenges->verify($request, LoginChallengeService::PORTAL_SUPERADMIN, requireCaptcha: false);

        $vault = $request->session()->get('erp_auth_vault', []);

        $request->authenticate();

        $challenges->clear($request, LoginChallengeService::PORTAL_SUPERADMIN);

        if (! $request->user()?->hasRole('super-admin')) {
            if (count($vault) > 0) {
                $fallbackId = (int) array_key_first($vault);
                Auth::guard('web')->loginUsingId($fallbackId);
            } else {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw ValidationException::withMessages([
                'email' => 'This portal is reserved for Developer Super-Admin accounts. Use the standard Mill login.',
            ]);
        }

        $user = $request->user();
        $vault[$user->id] = [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username ?: $user->email,
            'role' => optional($user->getRoleNames())->first() ?: 'super-admin',
        ];
        $request->session()->put('erp_auth_vault', $vault);
        $request->session()->regenerate();
        $request->session()->flash('erp_bind_tab_user', (string) $user->id);

        return redirect()->route('superadmin.index');
    }
}
