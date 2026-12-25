{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
<x-guest-layout>
    <div class="mb-6">
        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-brand-600 dark:text-brand-400">
            Account recovery
        </p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-surface-ink">
            Reset password
        </h1>
        <p class="mt-1.5 text-sm text-surface-soft">
            {{ __('Forgot your password? No problem. Just let us know your email address and we will email you a password reset link that will allow you to choose a new one.') }}
        </p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="mail" :size="17" />
                </span>
                <x-text-input id="email"
                              class="block w-full py-2.5 ps-10 pe-3.5 text-sm"
                              type="email"
                              name="email"
                              :value="old('email')"
                              required
                              autofocus
                              placeholder="name@company.com" />
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <button type="submit" class="btn-primary w-full py-2.5 text-sm font-semibold shadow-md shadow-brand-600/20">
            {{ __('Email Password Reset Link') }}
        </button>

        <p class="text-center text-xs text-surface-soft">
            <a href="{{ route('login') }}" class="font-medium text-brand-600 transition hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                ← Back to sign in
            </a>
        </p>
    </form>
</x-guest-layout>
