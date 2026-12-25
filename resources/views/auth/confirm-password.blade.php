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
            Security check
        </p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-surface-ink">
            Confirm password
        </h1>
        <p class="mt-1.5 text-sm text-surface-soft">
            {{ __('This is a secure area of the application. Please confirm your password before continuing.') }}
        </p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="lock" :size="17" />
                </span>
                <x-text-input id="password" class="block w-full py-2.5 ps-10 pe-3.5 text-sm"
                              type="password"
                              name="password"
                              required autocomplete="current-password" />
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <button type="submit" class="btn-primary w-full py-2.5 text-sm font-semibold shadow-md shadow-brand-600/20">
            {{ __('Confirm') }}
        </button>
    </form>
</x-guest-layout>
