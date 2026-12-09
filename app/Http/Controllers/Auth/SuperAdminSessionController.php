<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperAdminSessionController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user()?->hasRole('super-admin')) {
            return redirect()->route('superadmin.index');
        }

        return view('auth.super-admin-login', [
            'activeMillUser' => $request->user(),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        if ($request->user() && ! $request->user()->hasRole('super-admin')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $request->authenticate();

        if (! $request->user()?->hasRole('super-admin')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'This portal is reserved for Developer Super-Admin accounts. Use the standard Mill login.',
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('superadmin.index', absolute: false));
    }
}
