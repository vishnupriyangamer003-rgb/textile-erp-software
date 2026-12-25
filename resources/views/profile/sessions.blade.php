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
<x-app-layout title="Session & Login Settings">
    <x-page-header
        title="Advanced Session & Login Settings"
        subtitle="Manage your active devices, Chrome-style multi-tab accounts, cross-tab sync, and session security."
    >
        <x-slot name="actions">
            <a href="{{ route('profile.edit') }}" class="btn-secondary">Back to Profile</a>
        </x-slot>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Multi-Tab Browser Vault --}}
        <x-card title="Multi-Tab Account Vault" class="lg:col-span-2">
            <p class="mb-4 text-xs text-surface-soft">
                Each browser tab keeps its own active login via <code class="font-mono">sessionStorage</code> so you can use multiple accounts side-by-side without overwriting each other.
            </p>

            @if (count($vaultAccounts) === 0)
                <p class="text-sm text-surface-soft">Only your current account is signed in.</p>
            @else
                <div class="space-y-2">
                    @foreach ($vaultAccounts as $acc)
                        @php
                            $isCurrent = (int) ($acc['id'] ?? 0) === (int) $user->id;
                        @endphp
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-surface-line bg-surface-base/60 px-3.5 py-2.5 text-sm">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold text-surface-ink">{{ $acc['name'] ?? $acc['username'] }}</span>
                                    <span class="pill pill-info">{{ $acc['role'] ?? 'user' }}</span>
                                    @if ($isCurrent)
                                        <span class="pill pill-success">Active in this tab</span>
                                    @endif
                                </div>
                                <div class="text-xs text-surface-soft">{{ $acc['username'] ?? '' }}</div>
                            </div>

                            <div class="flex items-center gap-2">
                                @if (! $isCurrent)
                                    <a href="{{ route('dashboard', ['_eu' => $acc['id']]) }}" class="btn-secondary py-1 text-xs">
                                        Switch this tab
                                    </a>
                                    <form method="POST" action="{{ route('profile.sessions.vault_remove', $acc['id']) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-icon-danger" title="Remove from vault" aria-label="Remove account">
                                            <x-icon name="trash" :size="15" />
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ route('login') }}" target="_blank" class="btn-secondary">
                    <x-icon name="plus" :size="15" /> Open Mill Login in New Tab
                </a>
                @if (auth()->user()?->hasRole('super-admin'))
                    <a href="{{ route('superadmin.login') }}" target="_blank" class="btn-secondary">
                        <x-icon name="shield" :size="15" /> Open /super-admin in New Tab
                    </a>
                @endif
            </div>
        </x-card>

        {{-- Browser Tab & Sync Preferences --}}
        <x-card title="Browser Tab & Sync Controls">
            <div class="space-y-3 text-sm"
                 x-data="{
                     tabUser: sessionStorage.getItem('erp-tab-user') || '{{ $user->id }}',
                     syncEnabled: localStorage.getItem('erp-sync-prefs') !== 'off',
                     toggleSync() {
                         this.syncEnabled = ! this.syncEnabled;
                         localStorage.setItem('erp-sync-prefs', this.syncEnabled ? 'on' : 'off');
                     }
                 }">
                <div class="rounded-lg border border-surface-line bg-surface-base/60 p-3 text-xs">
                    <div class="font-semibold text-surface-ink">Session Driver &amp; Lifetime</div>
                    <div class="mt-1 text-surface-soft">
                        Driver: <code class="font-mono text-surface-ink">{{ $sessionDriver }}</code> ·
                        Timeout: <strong class="text-surface-ink">{{ $sessionLifetime }} mins</strong>
                    </div>
                    <div class="mt-1 text-surface-soft">
                        Current Tab Lock ID: <code class="font-mono text-brand-600 dark:text-brand-400" x-text="tabUser"></code>
                    </div>
                </div>

                <label class="flex cursor-pointer items-center justify-between rounded-lg border border-surface-line p-3">
                    <span>
                        <span class="block font-medium text-surface-ink">Sync Theme &amp; Effects Across Tabs</span>
                        <span class="block text-xs text-surface-soft">Mirrors dark/light &amp; fun-effects changes live</span>
                    </span>
                    <input type="checkbox" :checked="syncEnabled" @change="toggleSync()" class="rounded border-surface-line">
                </label>

                <button type="button"
                        @click="$store.theme.toggle()"
                        class="btn-secondary w-full justify-between">
                    <span>Colour Theme</span>
                    <span class="pill pill-neutral" x-text="$store.theme.mode"></span>
                </button>

                <button type="button"
                        @click="$store.motion.toggle()"
                        class="btn-secondary w-full justify-between">
                    <span>Fun Effects &amp; Animations</span>
                    <span class="pill pill-neutral" x-text="$store.motion.enabled ? 'On' : 'Off'"></span>
                </button>
            </div>
        </x-card>
    </div>

    {{-- Active Database Sessions --}}
    <x-card title="Active Browser & Device Sessions" class="mt-6">
        @if ($sessions->isEmpty())
            <p class="text-sm text-surface-soft">
                No database-tracked sessions found (current driver: <code class="font-mono">{{ $sessionDriver }}</code>).
            </p>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Device / Browser</th>
                            <th>IP Address</th>
                            <th>Last Active</th>
                            <th class="text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sessions as $sess)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <span class="font-medium text-surface-ink">{{ $sess['device'] }}</span>
                                        @if ($sess['is_current'])
                                            <span class="pill pill-success">This Browser</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="font-mono text-xs text-surface-soft">{{ $sess['ip_address'] }}</td>
                                <td class="text-xs text-surface-soft">
                                    {{ $sess['last_active_at']->diffForHumans() }}
                                    <span class="text-[11px] opacity-75">({{ $sess['last_active_at']->format('Y-m-d H:i') }})</span>
                                </td>
                                <td class="text-right">
                                    @if (! $sess['is_current'])
                                        <form method="POST" action="{{ route('profile.sessions.revoke_one', $sess['id']) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn-icon-danger" title="Revoke session" aria-label="Revoke session">
                                                <x-icon name="trash" :size="15" />
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-surface-soft">Active</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('profile.sessions.revoke_others') }}"
                  class="mt-5 flex flex-wrap items-end gap-3 border-t border-surface-line pt-4">
                @csrf
                @method('DELETE')

                <div class="min-w-[220px] flex-1 max-w-xs">
                    <label class="label" for="revoke_password">Confirm password to sign out other devices</label>
                    <input id="revoke_password" name="password" type="password" required placeholder="Current password" class="field">
                    <x-input-error :messages="$errors->get('password')" class="mt-1" />
                </div>

                <button type="submit" class="btn-secondary">
                    Sign Out Other Browser Sessions
                </button>
            </form>
        @endif
    </x-card>
</x-app-layout>
