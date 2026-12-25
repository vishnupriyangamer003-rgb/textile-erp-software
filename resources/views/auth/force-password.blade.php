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
            One more step
        </p>
        <h1 class="mt-1.5 text-2xl font-bold tracking-tight text-surface-ink">
            Choose a new password
        </h1>
        <p class="mt-1.5 text-sm text-surface-soft">
            {{ $reason }}
        </p>
    </div>

    <form method="POST" action="{{ route('password.force.store') }}" class="space-y-5">
        @csrf

        <!-- New password -->
        <div>
            <x-input-label for="password" value="New password" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="lock" :size="17" />
                </span>
                <x-text-input id="password" class="block w-full py-2.5 ps-10 pe-3.5 text-sm"
                              type="password"
                              name="password"
                              required
                              autocomplete="new-password"
                              placeholder="At least {{ $policy['password_min_length'] }} characters" />
            </div>
            <p class="mt-1.5 text-xs text-surface-soft">
                Your company requires at least {{ $policy['password_min_length'] }} characters.
                @if (! empty($policy['password_expiry_days']))
                    It must be changed again after {{ $policy['password_expiry_days'] }} days.
                @endif
            </p>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm password -->
        <div>
            <x-input-label for="password_confirmation" value="Repeat the new password" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="lock" :size="17" />
                </span>
                <x-text-input id="password_confirmation" class="block w-full py-2.5 ps-10 pe-3.5 text-sm"
                              type="password"
                              name="password_confirmation"
                              required
                              autocomplete="new-password"
                              placeholder="Type it once more" />
            </div>
        </div>

        <button type="submit" class="btn-primary w-full py-2.5 text-sm font-semibold shadow-md shadow-brand-600/20">
            Save password and continue
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4">
        @csrf
        <button type="submit" class="w-full text-center text-sm text-surface-soft underline-offset-4 hover:text-surface-ink hover:underline">
            Sign out instead
        </button>
    </form>
</x-guest-layout>
