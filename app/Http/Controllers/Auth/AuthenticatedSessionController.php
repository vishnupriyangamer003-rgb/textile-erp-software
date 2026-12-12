<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\SuperAdmin\PasswordPolicyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
    public function create(Request $request): View
    {
        return view('auth.login', [
            'rememberAllowed' => PasswordPolicyService::rememberAllowedFor($request->old('email')),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $vault = $request->session()->get('erp_auth_vault', []);

        $request->authenticate();

        $user = $request->user();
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
        $vault = $request->session()->get('erp_auth_vault', []);
        $requestedId = (int) ($request->input('_eu') ?: $request->header('X-Erp-User') ?: ($request->user()?->id ?? 0));

        if ($requestedId > 0) {
            unset($vault[$requestedId]);
        }

        if (count($vault) > 0) {
            $request->session()->put('erp_auth_vault', $vault);
            $nextId = (int) array_key_first($vault);
            Auth::guard('web')->loginUsingId($nextId);

            return redirect('/login')->with('erp_clear_tab_user', true);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/')->with('erp_clear_tab_user', true);
    }
}
