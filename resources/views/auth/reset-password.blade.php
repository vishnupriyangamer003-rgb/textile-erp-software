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
            Security
        </p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-surface-ink">
            Choose a new password
        </h1>
        <p class="mt-1.5 text-sm text-surface-soft">
            Enter your email and set a new password for your account.
        </p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf

        <!-- Password Reset Token -->
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="mail" :size="17" />
                </span>
                <x-text-input id="email" class="block w-full py-2.5 ps-10 pe-3.5 text-sm" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="lock" :size="17" />
                </span>
                <x-text-input id="password" class="block w-full py-2.5 ps-10 pe-3.5 text-sm" type="password" name="password" required autocomplete="new-password" />
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="lock" :size="17" />
                </span>
                <x-text-input id="password_confirmation" class="block w-full py-2.5 ps-10 pe-3.5 text-sm"
                              type="password"
                              name="password_confirmation" required autocomplete="new-password" />
            </div>
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="pt-1">
            <button type="submit" class="btn-primary w-full py-2.5 text-sm font-semibold shadow-md shadow-brand-600/20">
                {{ __('Reset Password') }}
            </button>
        </div>
    </form>
</x-guest-layout>
