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
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SessionSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $currentSessionId = $request->session()->getId();
        $sessions = collect();

        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            $sessions = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->get()
                ->map(function (object $row) use ($currentSessionId): array {
                    $agent = (string) ($row->user_agent ?? '');

                    return [
                        'id' => $row->id,
                        'ip_address' => $row->ip_address ?: 'Unknown IP',
                        'device' => $this->describeUserAgent($agent),
                        'user_agent' => $agent,
                        'is_current' => $row->id === $currentSessionId,
                        'last_active_at' => Carbon::createFromTimestamp((int) $row->last_activity),
                    ];
                });
        }

        $vaultAccounts = array_values((array) $request->session()->get('erp_auth_vault', []));

        return view('profile.sessions', [
            'user' => $user,
            'sessions' => $sessions,
            'vaultAccounts' => $vaultAccounts,
            'sessionDriver' => (string) config('session.driver'),
            'sessionLifetime' => (int) config('session.lifetime'),
        ]);
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $deleted = 0;
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            $deleted = DB::table(config('session.table', 'sessions'))
                ->where('user_id', $request->user()->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        return redirect()->route('profile.sessions.index')
            ->with('success', "Signed out {$deleted} other active session(s).");
    }

    public function revokeSingleSession(Request $request, string $sessionId): RedirectResponse
    {
        if ($sessionId === $request->session()->getId()) {
            return redirect()->route('profile.sessions.index')
                ->with('error', 'Use Log Out to end your current session.');
        }

        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $request->user()->id)
                ->where('id', $sessionId)
                ->delete();
        }

        return redirect()->route('profile.sessions.index')
            ->with('success', 'Selected device session revoked.');
    }

    public function removeVaultAccount(Request $request, int $userId): RedirectResponse
    {
        if ($userId === (int) $request->user()->id) {
            return redirect()->route('profile.sessions.index')
                ->with('error', 'Cannot remove the active tab account from here; use Log Out instead.');
        }

        $vault = $request->session()->get('erp_auth_vault', []);
        unset($vault[$userId]);
        $request->session()->put('erp_auth_vault', $vault);

        return redirect()->route('profile.sessions.index')
            ->with('success', 'Account removed from browser tab vault.');
    }

    private function describeUserAgent(string $ua): string
    {
        if ($ua === '') {
            return 'Unknown Browser / Device';
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Microsoft Edge',
            str_contains($ua, 'Chrome/') => 'Google Chrome',
            str_contains($ua, 'Firefox/') => 'Mozilla Firefox',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'Web Browser',
        };

        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Device',
        };

        return "{$browser} on {$os}";
    }
}
