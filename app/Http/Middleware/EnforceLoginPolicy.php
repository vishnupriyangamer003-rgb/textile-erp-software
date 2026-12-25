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

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\SuperAdmin\PasswordPolicyService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 26.3 — the two rules that can only be enforced once a user is signed in:
 *
 *  1. **Session window.** Every sign-in stamps `login_policy_at`; a request that
 *     arrives after the company's `session_minutes` signs the user out with a
 *     plain-English reason instead of letting the tab live forever.
 *  2. **Forced password change.** `users.must_change_password` (Phase 25),
 *     `require_change_on_first_login` and an expired password all funnel into
 *     the same screen — every route except the change itself (and logout) is
 *     redirected until a new password is saved.
 *
 * Registered last in the `web` group so the tab vault, company scope and tenant
 * controls have already resolved the right identity by the time it runs.
 */
class EnforceLoginPolicy
{
    public function __construct(private readonly SuperAdminControlResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $policy = $this->resolver->loginPolicy($user->company_id);
        $session = $request->session();

        // ---- 1. per-company session window ---------------------------------
        $startedAt = $session->get('login_policy_at');

        if ($startedAt === null) {
            // Sessions created before this phase (or restored by a remember-me
            // cookie) get a fresh window instead of being kicked immediately.
            $session->put('login_policy_at', now()->toDateTimeString());
        } else {
            $minutes = max(1, (int) ($policy['session_minutes'] ?? 120));
            $expiresAt = Carbon::parse($startedAt)->addMinutes($minutes);

            if ($expiresAt->isPast()) {
                Auth::logout();
                $session->invalidate();
                $session->regenerateToken();

                return redirect()->route('login')->with(
                    'error',
                    "Your session ended after {$minutes} minutes, as set by your company's sign-in policy. Please sign in again."
                );
            }
        }

        // ---- 2. forced password change -------------------------------------
        // Skipped while a Super-Admin is visiting this login (PLAN 27.3):
        // impersonation grants identity, never power over someone else's
        // credentials — the visitor must not be pushed into, and must not be
        // able to complete, the target's password change.
        if (! impersonating()
            && $this->mustChangePassword($user, $policy)
            && ! $request->routeIs('password.force*')
            && ! $request->routeIs('logout')
        ) {
            return redirect()->route('password.force')->with(
                'info',
                'Please choose a new password before continuing.'
            );
        }

        return $next($request);
    }

    /**
     * @param  array<string, int|bool|null>  $policy
     */
    private function mustChangePassword(User $user, array $policy): bool
    {
        if ((bool) $user->must_change_password) {
            return true;
        }

        // A new hire under a company that demands a first-sign-in change: the
        // password has never been chosen by the user themselves.
        if ((bool) ($policy['require_change_on_first_login'] ?? false) && $user->password_changed_at === null) {
            return true;
        }

        return PasswordPolicyService::isExpired($user);
    }
}
