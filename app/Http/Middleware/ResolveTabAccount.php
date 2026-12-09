<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chrome-profile-style per-tab session isolation:
 *
 * When multiple accounts are signed in within the same browser session
 * (`session('erp_auth_vault')`), each tab identifies its own user via
 * `_eu` (query/form) or `X-Erp-User` (fetch). Only user IDs already present
 * in the server-side encrypted `erp_auth_vault` may be activated, preventing
 * any URL spoofing while keeping each tab's login independent.
 */
class ResolveTabAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestedId = (int) ($request->header('X-Erp-User') ?: $request->input('_eu') ?: 0);

        if ($requestedId > 0) {
            /** @var array<int, array<string, mixed>> $vault */
            $vault = $request->session()->get('erp_auth_vault', []);

            if (isset($vault[$requestedId])) {
                $current = $request->user();
                if (! $current || (int) $current->id !== $requestedId) {
                    $vaultUser = User::query()->find($requestedId);
                    if ($vaultUser) {
                        Auth::guard('web')->setUser($vaultUser);
                        $request->setUserResolver(static fn () => $vaultUser);
                        $request->attributes->set('erp_tab_user_resolved', true);
                    }
                } else {
                    $request->attributes->set('erp_tab_user_resolved', true);
                }
            }
        }

        // Keep authenticated user synced into the vault automatically.
        if ($user = $request->user()) {
            $vault = $request->session()->get('erp_auth_vault', []);
            if (! isset($vault[$user->id])) {
                $vault[$user->id] = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username ?: $user->email,
                    'role' => optional($user->getRoleNames())->first() ?: 'user',
                ];
                $request->session()->put('erp_auth_vault', $vault);
            }
        }

        return $next($request);
    }
}
