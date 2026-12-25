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
use App\Support\Demo\DemoDailyResetService;
use App\Support\SuperAdmin\PasswordPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     *
     * Phase 26.3 — "Remember me" is offered only when the submitted identifier
     * (carried over from a failed attempt as old input) resolves to a company
     * whose policy allows it; on a first visit there is nothing to resolve yet,
     * so the box is shown and the POST is what enforces the rule.
     */
    public function create(Request $request, LoginChallengeService $challenges, DemoDailyResetService $dailyReset): View
    {
        $dailyReset->ensureResetForToday();

        return view('auth.login', [
            'rememberAllowed' => PasswordPolicyService::rememberAllowedFor($request->old('email')),
            'loginChallenge' => $challenges->issueTimer($request, LoginChallengeService::PORTAL_COMPANY),
            'captcha' => $challenges->issueCaptcha($request),
        ]);
    }

    /**
     * Refresh the login security timer (and logical CAPTCHA for company portal).
     */
    public function refreshChallenge(Request $request, LoginChallengeService $challenges): JsonResponse
    {
        $portal = $request->query('portal') === LoginChallengeService::PORTAL_SUPERADMIN
            ? LoginChallengeService::PORTAL_SUPERADMIN
            : LoginChallengeService::PORTAL_COMPANY;

        $timer = $challenges->issueTimer($request, $portal);
        $payload = [
            'token' => $timer['token'],
            'expires_at' => $timer['expires_at'],
            'ttl' => $timer['ttl'],
        ];

        if ($portal === LoginChallengeService::PORTAL_COMPANY) {
            $captcha = $challenges->issueCaptcha($request);
            $payload['captcha_svg'] = $captcha['svg'];
        }

        return response()->json($payload);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request, LoginChallengeService $challenges, DemoDailyResetService $dailyReset): RedirectResponse
    {
        $dailyReset->ensureResetForToday();
        $challenges->verify($request, LoginChallengeService::PORTAL_COMPANY, requireCaptcha: true);

        $vault = $request->session()->get('erp_auth_vault', []);

        $request->authenticate();

        $user = $request->user();
        if ($user && $user->hasRole('super-admin')) {
            if (count($vault) > 0) {
                $fallbackId = (int) array_key_first($vault);
                Auth::guard('web')->loginUsingId($fallbackId);
            } else {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        $challenges->clear($request, LoginChallengeService::PORTAL_COMPANY);

        if ($user && $user->hasTwoFactorEnabled()) {
            Auth::logout();
            $request->session()->put([
                '2fa.user_id' => $user->id,
                '2fa.remember' => $request->boolean('remember'),
            ]);

            return redirect()->route('two-factor.challenge');
        }

        if ($user) {
            $vault[$user->id] = [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username ?: $user->email,
                'role' => optional($user->getRoleNames())->first() ?: 'user',
            ];
            $request->session()->put('erp_auth_vault', $vault);
        }

        $request->session()->regenerate();
        if ($user) {
            $request->session()->flash('erp_bind_tab_user', (string) $user->id);
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Phase 27.3 — while a Super-Admin is visiting a company login, "sign
        // out" ends the WHOLE session. Without this guard the tab-vault hop
        // below would quietly re-appear as the Super-Admin instead of logging
        // out, and the Logout event that closes the `x_impersonations` row
        // would never fire — leaving a visit that looks live forever.
        $visiting = impersonating();
        $wasSuperAdmin = (bool) ($request->user()?->hasRole('super-admin') ?? false);
        $logoutTarget = ($wasSuperAdmin && $request->input('redirect_to') === 'superadmin')
            ? route('superadmin.login')
            : '/';

        $vault = $request->session()->get('erp_auth_vault', []);
        $requestedId = (int) ($request->input('_eu') ?: $request->header('X-Erp-User') ?: ($request->user()?->id ?? 0));

        if (! $visiting && $requestedId > 0) {
            unset($vault[$requestedId]);
        }

        if (! $visiting && count($vault) > 0) {
            $request->session()->put('erp_auth_vault', $vault);
            $nextId = (int) array_key_first($vault);
            Auth::guard('web')->loginUsingId($nextId);

            return redirect($logoutTarget === '/' ? '/login' : $logoutTarget)->with('erp_clear_tab_user', true);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect($logoutTarget)->with('erp_clear_tab_user', true);
    }
}
