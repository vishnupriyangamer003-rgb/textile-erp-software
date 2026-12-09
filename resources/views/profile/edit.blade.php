<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Profile') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (auth()->user()?->hasRole('super-admin'))
                <div class="p-4 sm:p-8 bg-white dark:bg-surface-card border border-surface-line shadow sm:rounded-lg flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-medium text-surface-ink">Advanced Session &amp; Login Settings</h3>
                        <p class="mt-1 text-sm text-surface-soft">Manage active devices, multi-tab Chrome vault logins, and cross-tab sync.</p>
                    </div>
                    <a href="{{ route('profile.sessions.index') }}" class="btn-primary">Open Session Settings</a>
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
