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
{{-- The new password exists for exactly this one page view. --}}
@if (session('temp_password'))
    <div class="mb-6 rounded-xl border border-emerald-300/70 bg-emerald-50/80 p-4 text-sm text-emerald-900 dark:border-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-100">
        <p class="font-semibold">
            Temporary password for {{ session('temp_password')['name'] }} ({{ session('temp_password')['email'] }})
        </p>
        <p class="mt-1">
            Copy it now — it is shown only here and is never stored anywhere readable.
            <code class="rounded bg-white/70 px-2 py-1 font-mono text-base dark:bg-black/30">{{ session('temp_password')['password'] }}</code>
        </p>
        <p class="mt-1 text-xs opacity-80">Give it to them once. They must change it at their next sign-in.</p>
    </div>
@endif

{{-- At-a-glance numbers --}}
<div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
    <div class="erp-card p-4">
        <p class="text-xs uppercase tracking-wider text-surface-soft">Logins</p>
        <p class="mt-1 text-2xl font-bold">{{ $summary['total'] }}</p>
    </div>
    <div class="erp-card p-4">
        <p class="text-xs uppercase tracking-wider text-surface-soft">Can sign in</p>
        <p class="mt-1 text-2xl font-bold text-emerald-600">{{ $summary['active'] }}</p>
    </div>
    <div class="erp-card p-4">
        <p class="text-xs uppercase tracking-wider text-surface-soft">Blocked</p>
        <p class="mt-1 text-2xl font-bold {{ $summary['blocked'] > 0 ? 'text-rose-600' : '' }}">{{ $summary['blocked'] }}</p>
    </div>
    <div class="erp-card p-4">
        <p class="text-xs uppercase tracking-wider text-surface-soft">Never signed in</p>
        <p class="mt-1 text-2xl font-bold">{{ $summary['never_signed_in'] }}</p>
    </div>
    <div class="erp-card p-4">
        <p class="text-xs uppercase tracking-wider text-surface-soft">Must change password</p>
        <p class="mt-1 text-2xl font-bold">{{ $summary['must_change'] }}</p>
    </div>
    <div class="erp-card p-4">
        <p class="text-xs uppercase tracking-wider text-surface-soft">Temporarily locked</p>
        <p class="mt-1 text-2xl font-bold {{ $summary['locked'] > 0 ? 'text-amber-600' : '' }}">{{ $summary['locked'] }}</p>
    </div>
</div>

{{-- Add a login --}}
<x-card title="Add a login" class="mb-6" :subtitle="'Creates a sign-in for ' . $company->name . ' with a temporary password you hand over once.'">
    <form method="POST" action="{{ route('superadmin.users.store', $company) }}" class="space-y-4">
        @csrf
        @if (!empty($studioTab))
            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
        @endif

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="label" for="new_name">Full name</label>
                <input id="new_name" name="name" type="text" required maxlength="120"
                       value="{{ old('name') }}" placeholder="e.g. Ravi Kumar" class="field">
            </div>

            <div>
                <label class="label" for="new_email">Email (used to sign in)</label>
                <input id="new_email" name="email" type="email" required maxlength="191"
                       value="{{ old('email') }}" placeholder="ravi@mill.com" class="field">
            </div>

            <div>
                <label class="label" for="new_role">Role</label>
                <select id="new_role" name="role" class="field" required>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected(old('role') === $role)>{{ ucfirst($role) }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-surface-soft">Super-Admin cannot be granted from this screen.</p>
            </div>
        </div>

        <div>
            <label class="label" for="new-login-pw">Temporary password (auto-generated — copy it once)</label>
            <div class="flex flex-wrap items-center gap-2">
                <input id="new-login-pw" name="password" type="text" required minlength="8" maxlength="200"
                       autocomplete="new-password" spellcheck="false"
                       value="{{ old('password', $tempPassword) }}"
                       class="field font-mono sm:max-w-md">
                <button type="button" class="btn-ghost"
                        onclick="document.getElementById('new-login-pw').value = window.erpRandomPassword();">
                    Regenerate
                </button>
            </div>
            <p class="mt-1 text-xs text-surface-soft">This person must change it at their next sign-in.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="store_reason">Reason (required)</label>
                <input id="store_reason" name="reason" type="text" required maxlength="500"
                       value="{{ old('reason') }}" placeholder="e.g. New accounts clerk joined the mill" class="field">
            </div>
        </div>

        <button type="submit" class="btn-primary">Create login</button>
    </form>
</x-card>

{{-- Every login of this company --}}
<x-card title="Every login of this company" :pad="false" x-data="{ open: null }">
    @if ($users->isEmpty())
        <x-empty
            title="No logins yet"
            description="Nobody from this company can sign in yet. Add the first one above, or run the setup wizard to build the company first."
            icon="key"
        >
            <x-slot name="action">
                <a href="{{ route('onboarding.index') }}" class="btn-secondary">Open the setup wizard</a>
            </x-slot>
        </x-empty>
    @else
        <div class="overflow-x-auto">
            <table class="erp-table">
                <thead>
                    <tr>
                        <th>Login</th>
                        <th>Role</th>
                        <th>Last signed in</th>
                        <th>Status</th>
                        <th>Password</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $person)
                        @php
                            $control = $controls->get($person->id);
                            $roleName = $person->getRoleNames()->first() ?? '—';
                            $isBlocked = ! (bool) $person->is_active;
                            $lastLogin = $person->last_login_at !== null
                                ? \Illuminate\Support\Carbon::parse($person->last_login_at)->format('Y-m-d H:i')
                                : null;
                        @endphp
                        <tr>
                            <td>
                                <span class="font-semibold">{{ $person->name }}</span>
                                <span class="block text-xs text-surface-soft">{{ $person->email }}</span>
                                @if ($control?->blocked_reason)
                                    <span class="mt-1 block text-xs text-rose-600">
                                        Blocked: {{ $control->blocked_reason }}
                                        @if ($control->blocked_at)
                                            ({{ $control->blocked_at->format('Y-m-d H:i') }})
                                        @endif
                                    </span>
                                @endif
                            </td>
                            <td><span class="pill pill-info">{{ $roleName }}</span></td>
                            <td class="whitespace-nowrap text-sm">
                                @if ($lastLogin)
                                    {{ $lastLogin }}
                                @else
                                    <span class="text-surface-soft">Never signed in</span>
                                @endif
                            </td>
                            <td>
                                @if ($isBlocked)
                                    <span class="pill pill-danger">Blocked</span>
                                @else
                                    <span class="pill pill-success">Active</span>
                                @endif
                                @if ($control?->isLocked())
                                    <span class="pill pill-warning ml-1">Locked until {{ $control->locked_until->format('H:i') }}</span>
                                @endif
                            </td>
                            <td class="text-xs">
                                @if ((bool) $person->must_change_password)
                                    <span class="pill pill-warning">Change at next sign-in</span>
                                @else
                                    <span class="text-surface-soft">Normal</span>
                                @endif
                                @if ($person->password_changed_at)
                                    <span class="mt-1 block text-surface-soft">
                                        Changed {{ \Illuminate\Support\Carbon::parse($person->password_changed_at)->format('Y-m-d') }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-right">
                                <button type="button"
                                        @click="open = open === {{ $person->id }} ? null : {{ $person->id }}"
                                        class="btn-ghost px-3 py-1 text-xs font-semibold">
                                    <span x-show="open !== {{ $person->id }}">Actions</span>
                                    <span x-show="open === {{ $person->id }}" x-cloak>Close</span>
                                </button>
                            </td>
                        </tr>

                        {{-- One expandable panel per login: everything that needs a reason lives here. --}}
                        <tr x-show="open === {{ $person->id }}" x-cloak>
                            <td colspan="6" class="bg-surface-muted/40 p-4">
                                <div class="grid gap-4 lg:grid-cols-3">

                                    <form method="POST" action="{{ route('superadmin.users.update', [$company, $person]) }}" class="erp-card space-y-3 p-4">
                                        @csrf
                                        @method('PUT')
                                        @if (!empty($studioTab))
                                            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                        @endif
                                        <h3 class="text-sm font-bold">Edit details</h3>
                                        <div>
                                            <label class="label" for="name_{{ $person->id }}">Full name</label>
                                            <input id="name_{{ $person->id }}" name="name" type="text" required maxlength="120"
                                                   value="{{ old('name.'.$person->id, $person->name) }}" class="field">
                                        </div>
                                        <div>
                                            <label class="label" for="email_{{ $person->id }}">Email</label>
                                            <input id="email_{{ $person->id }}" name="email" type="email" required maxlength="191"
                                                   value="{{ old('email.'.$person->id, $person->email) }}" class="field">
                                        </div>
                                        <div>
                                            <label class="label" for="update_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="update_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="e.g. Corrected a typo in the email" class="field">
                                        </div>
                                        <button type="submit" class="btn-secondary">Save details</button>
                                    </form>

                                    <form method="POST" action="{{ route('superadmin.users.role', [$company, $person]) }}" class="erp-card space-y-3 p-4">
                                        @csrf
                                        @if (!empty($studioTab))
                                            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                        @endif
                                        <h3 class="text-sm font-bold">Change role</h3>
                                        <div>
                                            <label class="label" for="role_{{ $person->id }}">Role</label>
                                            <select id="role_{{ $person->id }}" name="role" class="field">
                                                @foreach ($roles as $role)
                                                    <option value="{{ $role }}" @selected($roleName === $role)>{{ ucfirst($role) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="label" for="role_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="role_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="e.g. Promoted to manager" class="field">
                                        </div>
                                        <button type="submit" class="btn-secondary">Change role</button>
                                        <p class="text-xs text-surface-soft">Super-Admin can never be chosen here.</p>
                                    </form>

                                    <form method="POST" action="{{ route('superadmin.users.password', [$company, $person]) }}"
                                          class="erp-card space-y-3 p-4"
                                          data-confirm="Send {{ $person->name }} a brand-new password? The current one stops working immediately.">
                                        @csrf
                                        @if (!empty($studioTab))
                                            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                        @endif
                                        <h3 class="text-sm font-bold">Reset password</h3>
                                        <p class="text-xs text-surface-soft">
                                            Generates a new password, shows it to you once, and forces a change at next sign-in.
                                        </p>
                                        <div>
                                            <label class="label" for="pw_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="pw_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="e.g. Lost password reported" class="field">
                                        </div>
                                        <button type="submit" class="btn-secondary">Reset password</button>
                                    </form>

                                    <form method="POST"
                                          action="{{ $isBlocked
                                              ? route('superadmin.users.unblock', [$company, $person])
                                              : route('superadmin.users.block', [$company, $person]) }}"
                                          class="erp-card space-y-3 p-4"
                                          data-confirm="{{ $isBlocked
                                              ? 'Let ' . $person->name . ' sign in again?'
                                              : 'Block ' . $person->name . '? They will be signed out and cannot sign in again until you unblock them.' }}">
                                        @csrf
                                        @if (!empty($studioTab))
                                            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                        @endif
                                        <h3 class="text-sm font-bold">{{ $isBlocked ? 'Unblock this login' : 'Block this login' }}</h3>
                                        <div>
                                            <label class="label" for="block_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="block_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="{{ $isBlocked ? 'e.g. Suspicion cleared' : 'e.g. Reported by the mill owner' }}" class="field">
                                        </div>
                                        <button type="submit" class="{{ $isBlocked ? 'btn-secondary' : 'btn-danger' }}">
                                            {{ $isBlocked ? 'Unblock' : 'Block this login' }}
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('superadmin.users.revoke-sessions', [$company, $person]) }}"
                                          class="erp-card space-y-3 p-4"
                                          data-confirm="Sign {{ $person->name }} out of every device right now?">
                                        @csrf
                                        @if (!empty($studioTab))
                                            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                        @endif
                                        <h3 class="text-sm font-bold">Revoke sessions</h3>
                                        <p class="text-xs text-surface-soft">
                                            Ends every open session of this person. They are asked to sign in again on their next click.
                                        </p>
                                        <div>
                                            <label class="label" for="revoke_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="revoke_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="e.g. Laptop reported stolen" class="field">
                                        </div>
                                        <button type="submit" class="btn-secondary">Revoke sessions</button>
                                    </form>

                                    <form method="POST" action="{{ route('superadmin.users.force-change', [$company, $person]) }}"
                                          class="erp-card space-y-3 p-4"
                                          data-confirm="Require {{ $person->name }} to choose a new password at next sign-in?">
                                        @csrf
                                        @if (!empty($studioTab))
                                            <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                        @endif
                                        <input type="hidden" name="value" value="1">
                                        <h3 class="text-sm font-bold">Force change at next sign-in</h3>
                                        <p class="text-xs text-surface-soft">
                                            Use it for a new hire or after handing over a temporary password.
                                        </p>
                                        <div>
                                            <label class="label" for="force_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="force_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="e.g. First sign-in after joining" class="field">
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="submit" class="btn-secondary">Turn on</button>
                                        </div>
                                    </form>

                                    @if ((bool) $person->must_change_password)
                                        <form method="POST" action="{{ route('superadmin.users.force-change', [$company, $person]) }}" class="erp-card space-y-3 p-4">
                                            @csrf
                                            @if (!empty($studioTab))
                                                <input type="hidden" name="_studio_tab" value="{{ $studioTab }}">
                                            @endif
                                            <input type="hidden" name="value" value="0">
                                            <h3 class="text-sm font-bold">Turn the forced change OFF</h3>
                                            <div>
                                                <label class="label" for="clear_reason_{{ $person->id }}">Reason (required)</label>
                                                <input id="clear_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                       placeholder="e.g. Password already changed" class="field">
                                            </div>
                                            <button type="submit" class="btn-ghost">Turn off forced change</button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('superadmin.users.login-as', [$company, $person]) }}"
                                          class="erp-card space-y-3 p-4"
                                          data-confirm="Open {{ $person->name }}'s login and work as them until you leave?">
                                        @csrf
                                        <h3 class="text-sm font-bold">Login as {{ $person->name }}</h3>
                                        <p class="text-xs text-surface-soft">
                                            Land inside this login and see exactly what {{ $person->name }} sees — no password needed.
                                            A banner stays on screen and one click brings you back, and everything you do is recorded
                                            against your own name. Never available for a Super-Admin, a blocked login, or a suspended
                                            company.
                                        </p>
                                        <div>
                                            <label class="label" for="loginas_reason_{{ $person->id }}">Reason (required)</label>
                                            <input id="loginas_reason_{{ $person->id }}" name="reason" type="text" required maxlength="500"
                                                   placeholder="e.g. Checking what the clerk can reach" class="field">
                                        </div>
                                        <button type="submit" class="btn-secondary">Login as</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>

<script>
    window.erpRandomPassword = function (length) {
        length = length || 18;
        var alphabet = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789!@#$%^&*-_=+';
        var bytes = new Uint32Array(length);
        (window.crypto || window.msCrypto).getRandomValues(bytes);
        var out = '';
        for (var i = 0; i < length; i++) {
            out += alphabet[bytes[i] % alphabet.length];
        }
        return out;
    };
</script>
