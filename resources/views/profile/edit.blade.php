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
                    <h3 class="text-lg font-medium text-gray-900">Two-Factor Authentication (TOTP)</h3>
                    <p class="mt-1 text-sm text-gray-600">
                        Add an extra layer of security using any authenticator app (Google Authenticator, Authy, 1Password).
                    </p>

                    @php($u = auth()->user())
                    @if ($u->hasTwoFactorEnabled())
                        <p class="mt-3 text-sm font-semibold text-emerald-700">2FA is enabled on your account.</p>
                        <form method="post" action="{{ route('two-factor.disable') }}" class="mt-3">
                            @csrf
                            @method('delete')
                            <button type="submit" class="btn-secondary">Disable 2FA</button>
                        </form>
                    @elseif ($u->two_factor_secret)
                        @php($secret = \Illuminate\Support\Facades\Crypt::decryptString($u->two_factor_secret))
                        <div class="mt-3 rounded-lg border border-surface-line bg-surface-muted/40 p-3 text-xs">
                            <p class="font-semibold">Setup Key (Base32):</p>
                            <p class="mt-1 font-mono text-sm select-all">{{ $secret }}</p>
                        </div>
                        <form method="post" action="{{ route('two-factor.confirm') }}" class="mt-3 flex items-end gap-2">
                            @csrf
                            <div>
                                <label class="field-label" for="tfa_code">Confirm 6-digit code</label>
                                <input id="tfa_code" name="code" type="text" inputmode="numeric" maxlength="6" class="field" required>
                            </div>
                            <button type="submit" class="btn-primary">Confirm &amp; Enable</button>
                        </form>
                    @else
                        <form method="post" action="{{ route('two-factor.enable') }}" class="mt-3">
                            @csrf
                            <button type="submit" class="btn-primary">Enable 2FA</button>
                        </form>
                    @endif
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
