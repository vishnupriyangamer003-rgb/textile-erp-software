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
<x-app-layout :title="'Super-Admin · ' . $company->name">
    <x-page-header
        :title="'Super-Admin Control · ' . $company->name"
        :subtitle="'Company code: ' . $company->code . ' — Changes apply immediately and are written to the platform activity log.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.studio.show', $company) }}" class="btn-primary">Software Studio</a>
                <a href="{{ route('superadmin.templates.show', $company) }}" class="btn-secondary">Print Templates</a>
                <a href="{{ route('superadmin.index') }}" class="btn-secondary">All companies</a>
            </div>
        </x-slot>
    </x-page-header>

    <x-next-action
        message="Every change here applies immediately and is stamped with your reason in the platform activity log. Branding, menus, themes and print templates live in the Software Studio."
        :action-label="'Activity log'"
        :action-url="route('superadmin.activity')"
        tone="info"
    />

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- 1. Business Model & Operational Status --}}
        <x-card title="1. Business Mode & Operational Freeze (x_business_profiles)">
            <form method="POST" action="{{ route('superadmin.profile.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="business_mode">Business mode</label>
                        <select id="business_mode" name="business_mode" class="field">
                            @foreach ($businessModes as $key => $label)
                                <option value="{{ $key }}" @selected($controls['business_mode'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="label" for="operational_status">Operational status</label>
                        <select id="operational_status" name="operational_status" class="field">
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected($controls['operational_status'] === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="label" for="min_bulk_order_qty">Minimum bulk / B2B order qty (optional)</label>
                    <input id="min_bulk_order_qty" name="min_bulk_order_qty" type="number" step="0.000001" min="0"
                           value="{{ old('min_bulk_order_qty', $controls['min_bulk_order_qty']) }}" class="field">
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_pack_only_dispatch" value="1"
                               @checked($controls['require_pack_only_dispatch']) class="rounded border-surface-line">
                        <span>Require pack/bale-only dispatch (B2B bulk rule)</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_partner_approval" value="1"
                               @checked($controls['require_partner_approval']) class="rounded border-surface-line">
                        <span>Require partner approval before confirming orders</span>
                    </label>
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-start gap-2">
                        {{-- hidden 0 first: an unchecked box must post allow_crud=0, not vanish from the request --}}
                        <input type="hidden" name="allow_crud" value="0">
                        <input type="checkbox" name="allow_crud" value="1"
                               @checked(old('allow_crud', $controls['allow_crud'])) class="mt-0.5 rounded border-surface-line">
                        <span>
                            Allow Create / Edit / Delete (CRUD) for this company
                            <span class="block text-xs text-surface-soft">
                                Turn OFF for display-only mode: Create/Edit/Delete buttons disappear and writes are
                                refused, while viewing, reports, printing and CSV/PDF export keep working.
                            </span>
                        </span>
                    </label>
                </div>

                <div>
                    <label class="label" for="profile_reason">Change reason (required)</label>
                    <input id="profile_reason" name="reason" type="text" required placeholder="e.g. Enable B2B wholesale mode" class="field">
                </div>

                <button type="submit" class="btn-primary">Save business profile</button>
            </form>
        </x-card>

        {{-- 2. Tenant Quotas & Limits --}}
        <x-card title="2. Tenant Limits & Quotas (x_tenant_limits)">
            <form method="POST" action="{{ route('superadmin.limits.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="max_users">Max users</label>
                        <input id="max_users" name="max_users" type="number" min="0"
                               value="{{ old('max_users', $controls['limits']['max_users']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_branches">Max branches</label>
                        <input id="max_branches" name="max_branches" type="number" min="0"
                               value="{{ old('max_branches', $controls['limits']['max_branches']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_godowns">Max godowns</label>
                        <input id="max_godowns" name="max_godowns" type="number" min="0"
                               value="{{ old('max_godowns', $controls['limits']['max_godowns']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_products">Max products</label>
                        <input id="max_products" name="max_products" type="number" min="0"
                               value="{{ old('max_products', $controls['limits']['max_products']) }}" placeholder="Unlimited" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_attachment_mb">Max attachment MB</label>
                        <input id="max_attachment_mb" name="max_attachment_mb" type="number" min="1"
                               value="{{ old('max_attachment_mb', $controls['limits']['max_attachment_mb']) }}" placeholder="Default" class="field">
                    </div>
                    <div>
                        <label class="label" for="max_daily_orders">Max daily orders</label>
                        <input id="max_daily_orders" name="max_daily_orders" type="number" min="0"
                               value="{{ old('max_daily_orders', $controls['limits']['max_daily_orders']) }}" placeholder="Unlimited" class="field">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="allow_negative_stock_exception" value="1"
                           @checked($controls['limits']['allow_negative_stock_exception']) class="rounded border-surface-line">
                    <span>Allow authorised negative stock exception override</span>
                </label>

                <div>
                    <label class="label" for="limits_reason">Change reason (required)</label>
                    <input id="limits_reason" name="reason" type="text" required placeholder="e.g. Plan quota adjustment" class="field">
                </div>

                <button type="submit" class="btn-primary">Save tenant limits</button>
            </form>
        </x-card>

        {{-- 3. Module Kill-Switches --}}
        <x-card title="3. Module Kill-Switches (x_module_toggles)">
            <form method="POST" action="{{ route('superadmin.modules.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="space-y-2.5">
                    @foreach ($toggleableModules as $key => $label)
                        @php($mod = $controls['modules'][$key] ?? ['is_enabled' => true, 'disabled_reason' => null])
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-surface-line p-2.5 text-sm">
                            <label class="flex items-center gap-2 font-medium text-surface-ink">
                                <input type="checkbox" name="modules[{{ $key }}]" value="1"
                                       @checked($mod['is_enabled']) class="rounded border-surface-line">
                                <span>{{ $label }}</span>
                            </label>
                            <input type="text" name="disabled_reasons[{{ $key }}]"
                                   value="{{ $mod['disabled_reason'] }}"
                                   placeholder="Optional reason when off"
                                   aria-label="Reason when {{ $label }} is switched off"
                                   class="field max-w-xs py-1 text-xs">
                        </div>
                    @endforeach
                </div>

                <div>
                    <label class="label" for="modules_reason">Change reason (required)</label>
                    <input id="modules_reason" name="reason" type="text" required placeholder="e.g. Toggle modules for tenant plan" class="field">
                </div>

                <button type="submit" class="btn-primary">Save module toggles</button>
            </form>
        </x-card>

        {{-- 4. Formal & Calculation Rule Overrides --}}
        <x-card title="4. Formal & Calculation Rule Overrides (x_rule_overrides)">
            <form method="POST" action="{{ route('superadmin.rules.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="max_wastage_pct">Max wastage % cap</label>
                        <input id="max_wastage_pct" name="max_wastage_pct" type="number" step="0.01" min="0" max="100"
                               value="{{ old('max_wastage_pct', $controls['rules']['max_wastage_pct']) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="formula_precision">Formula rounding precision (0–6)</label>
                        <input id="formula_precision" name="formula_precision" type="number" min="0" max="6"
                               value="{{ old('formula_precision', $controls['rules']['formula_precision']) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="po_prefix">PO prefix override</label>
                        <input id="po_prefix" name="po_prefix" type="text" maxlength="16"
                               value="{{ old('po_prefix', $controls['rules']['po_prefix']) }}" placeholder="PO-" class="field">
                    </div>
                    <div>
                        <label class="label" for="mo_prefix">MO prefix override</label>
                        <input id="mo_prefix" name="mo_prefix" type="text" maxlength="16"
                               value="{{ old('mo_prefix', $controls['rules']['mo_prefix']) }}" placeholder="MO-" class="field">
                    </div>
                    <div>
                        <label class="label" for="so_prefix">SO prefix override</label>
                        <input id="so_prefix" name="so_prefix" type="text" maxlength="16"
                               value="{{ old('so_prefix', $controls['rules']['so_prefix']) }}" placeholder="SO-" class="field">
                    </div>
                    <div>
                        <label class="label" for="approval_qty_threshold">Approval qty threshold</label>
                        <input id="approval_qty_threshold" name="approval_qty_threshold" type="number" step="0.000001" min="0"
                               value="{{ old('approval_qty_threshold', $controls['rules']['approval_qty_threshold']) }}" class="field">
                    </div>
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="require_qc_before_issue" value="1"
                               @checked($controls['rules']['require_qc_before_issue']) class="rounded border-surface-line">
                        <span>Mandatory Quality Inspection before production issue</span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="strict_reservation_before_dispatch" value="1"
                               @checked($controls['rules']['strict_reservation_before_dispatch']) class="rounded border-surface-line">
                        <span>Strict stock reservation required before dispatch</span>
                    </label>
                </div>

                <div>
                    <label class="label" for="rules_reason">Change reason (required)</label>
                    <input id="rules_reason" name="reason" type="text" required placeholder="e.g. Formal wastage & QC rule override" class="field">
                </div>

                <button type="submit" class="btn-primary">Save rule overrides</button>
            </form>
        </x-card>

        {{-- 5. Per-Company Database Connection --}}
        <x-card title="5. Per-Company Database Connection (x_company_connections)">
            <div class="mb-4 space-y-2 text-sm">
                @if ($connection === null)
                    <span class="pill pill-neutral">Not configured — this company uses the default database</span>
                @elseif ($connection->is_active)
                    <span class="pill pill-success">Active — company data goes to <code>{{ $connection->database }}</code></span>
                @else
                    <span class="pill pill-warning">Saved but switched off — using the default database</span>
                @endif

                <p class="text-xs text-surface-soft">
                    Manual setup only: create the database yourself first (see <code>agent/RUNBOOK.md</code> §4),
                    enter its details below, save, then press <strong>Test connection</strong>. The software never
                    creates, changes or drops a database.
                </p>

                @if ($connection !== null && $connection->last_tested_at !== null)
                    <p class="text-xs text-surface-soft">
                        Last test {{ $connection->last_tested_at->format('Y-m-d H:i') }} ·
                        <span class="{{ $connection->last_test_status === \App\Models\SuperAdmin\XCompanyConnection::STATUS_OK ? 'text-emerald-600' : 'text-rose-600' }}">
                            {{ $connection->last_test_status }}
                        </span>
                    </p>
                    <p class="rounded-lg border border-surface-line p-2 text-xs text-surface-soft">{{ $connection->last_test_message }}</p>
                @endif
            </div>

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-rose-300 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-300">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('superadmin.connection.update', $company) }}" class="space-y-4">
                @csrf

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="conn_driver">Database type</label>
                        <select id="conn_driver" name="driver" class="field">
                            <option value="mysql" @selected(old('driver', $connection?->driver ?? 'mysql') === 'mysql')">MySQL / MariaDB (XAMPP)</option>
                            <option value="mariadb" @selected(old('driver', $connection?->driver) === 'mariadb')">MariaDB (dedicated driver)</option>
                            <option value="sqlite" @selected(old('driver', $connection?->driver) === 'sqlite')">SQLite file</option>
                        </select>
                    </div>
                    <div>
                        <label class="label" for="conn_port">Port</label>
                        <input id="conn_port" name="port" type="number" min="1" max="65535"
                               value="{{ old('port', $connection?->port ?? 3306) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_host">Host</label>
                        <input id="conn_host" name="host" type="text" maxlength="191" placeholder="127.0.0.1"
                               value="{{ old('host', $connection?->host ?? '127.0.0.1') }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_database">Database name (file path for SQLite)</label>
                        <input id="conn_database" name="database" type="text" maxlength="191" required
                               placeholder="textile_erp_alpha" value="{{ old('database', $connection?->database) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_username">Username</label>
                        <input id="conn_username" name="username" type="text" maxlength="64" placeholder="root"
                               value="{{ old('username', $connection?->username) }}" class="field">
                    </div>
                    <div>
                        <label class="label" for="conn_password">Password</label>
                        <input id="conn_password" name="password" type="password" maxlength="500" autocomplete="new-password"
                               placeholder="{{ $connection !== null && $connection->getRawOriginal('password') !== null
                                   ? 'Leave blank to keep the saved password'
                                   : 'Database password' }}" class="field">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1"
                           @checked(old('is_active', $connection?->is_active ?? false)) class="rounded border-surface-line">
                    <span>Use this database for {{ $company->name }} (switch off to fall back to the default database)</span>
                </label>

                <p class="text-xs text-surface-soft">
                    Connection name: <code>{{ $connection?->connection_name ?? $connectionName }}</code> (assigned automatically).
                </p>

                <div>
                    <label class="label" for="conn_reason">Change reason (required)</label>
                    <input id="conn_reason" name="reason" type="text" required
                           placeholder="e.g. Company Alpha moved to its own database" class="field">
                </div>

                <button type="submit" class="btn-primary">Save connection</button>
            </form>

            <form method="POST" action="{{ route('superadmin.connection.test', $company) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn-secondary">Test connection</button>
                <span class="ml-2 text-xs text-surface-soft">
                    Read-only: runs <code>SELECT 1</code> and counts tables — it never creates, changes or drops anything.
                </span>
            </form>
        </x-card>

        {{-- 6. Company Logins & Access --}}
        <x-card title="6. Company Logins & Access (users)">
            <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div class="rounded-lg border border-surface-line p-3">
                    <p class="text-xs uppercase tracking-wider text-surface-soft">Logins</p>
                    <p class="mt-1 text-xl font-bold">{{ $loginSummary['total'] }}</p>
                </div>
                <div class="rounded-lg border border-surface-line p-3">
                    <p class="text-xs uppercase tracking-wider text-surface-soft">Can sign in</p>
                    <p class="mt-1 text-xl font-bold text-emerald-600">{{ $loginSummary['active'] }}</p>
                </div>
                <div class="rounded-lg border border-surface-line p-3">
                    <p class="text-xs uppercase tracking-wider text-surface-soft">Blocked</p>
                    <p class="mt-1 text-xl font-bold {{ $loginSummary['blocked'] > 0 ? 'text-rose-600' : '' }}">{{ $loginSummary['blocked'] }}</p>
                </div>
                <div class="rounded-lg border border-surface-line p-3">
                    <p class="text-xs uppercase tracking-wider text-surface-soft">Never signed in</p>
                    <p class="mt-1 text-xl font-bold">{{ $loginSummary['never_signed_in'] }}</p>
                </div>
                <div class="rounded-lg border border-surface-line p-3">
                    <p class="text-xs uppercase tracking-wider text-surface-soft">Must change password</p>
                    <p class="mt-1 text-xl font-bold">{{ $loginSummary['must_change'] }}</p>
                </div>
                <div class="rounded-lg border border-surface-line p-3">
                    <p class="text-xs uppercase tracking-wider text-surface-soft">Temporarily locked</p>
                    <p class="mt-1 text-xl font-bold {{ $loginSummary['locked'] > 0 ? 'text-amber-600' : '' }}">{{ $loginSummary['locked'] }}</p>
                </div>
            </div>

            <p class="mb-4 text-sm text-surface-soft">
                Create a login, fix a name or email, reset a lost password, change a role, block or unblock somebody,
                sign them out of every device, or require a password change at next sign-in. Every action asks for a
                reason and is written to the platform activity log under the login area.
                Temporary and reset passwords are shown once and never stored.
            </p>

            <a href="{{ route('superadmin.users.index', $company) }}" class="btn-primary">
                Open Company Logins &amp; Access
            </a>
        </x-card>

        {{-- 7. Login & Session Policy --}}
        <x-card title="7. Login & Session Policy (x_login_policies)">
            <p class="mb-4 text-sm text-surface-soft">
                Set the sign-in rules for {{ $company->name }}. A user who types the wrong password
                <strong class="text-surface-ink">{{ $loginPolicy['lockout_attempts'] }}</strong> times is locked out for
                <strong class="text-surface-ink">{{ $loginPolicy['lockout_minutes'] }}</strong> minutes, and a session
                lasts <strong class="text-surface-ink">{{ $loginPolicy['session_minutes'] }}</strong> minutes.
                Rules apply to every login of this company only — other companies are untouched.
                Every save writes to the platform activity log under the login policy area.
            </p>

            @if ($errors->any())
                <div class="mb-4 rounded-lg border border-rose-300 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-300">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('superadmin.login-policy.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="lp_min_length">Minimum password length</label>
                        <input id="lp_min_length" name="password_min_length" type="number" min="6" max="64" required
                               value="{{ old('password_min_length', $loginPolicy['password_min_length']) }}" class="field">
                        <p class="mt-1 text-xs text-surface-soft">Between 6 and 64 characters. Applies to new logins, resets and password changes.</p>
                    </div>

                    <div>
                        <label class="label" for="lp_expiry_days">Change password every (days)</label>
                        <input id="lp_expiry_days" name="password_expiry_days" type="number" min="1" max="3650"
                               placeholder="Never"
                               value="{{ old('password_expiry_days', $loginPolicy['password_expiry_days']) }}" class="field">
                        <p class="mt-1 text-xs text-surface-soft">Leave blank for passwords that never expire. When set, an old password is asked to change at next sign-in.</p>
                    </div>

                    <div>
                        <label class="label" for="lp_lockout_attempts">Wrong attempts before lockout</label>
                        <input id="lp_lockout_attempts" name="lockout_attempts" type="number" min="3" max="20" required
                               value="{{ old('lockout_attempts', $loginPolicy['lockout_attempts']) }}" class="field">
                        <p class="mt-1 text-xs text-surface-soft">How many wrong passwords the account tolerates.</p>
                    </div>

                    <div>
                        <label class="label" for="lp_lockout_minutes">Lockout duration (minutes)</label>
                        <input id="lp_lockout_minutes" name="lockout_minutes" type="number" min="1" max="1440" required
                               value="{{ old('lockout_minutes', $loginPolicy['lockout_minutes']) }}" class="field">
                        <p class="mt-1 text-xs text-surface-soft">The account unlocks itself after this many minutes.</p>
                    </div>

                    <div>
                        <label class="label" for="lp_session_minutes">Session length (minutes)</label>
                        <input id="lp_session_minutes" name="session_minutes" type="number" min="5" max="1440" required
                               value="{{ old('session_minutes', $loginPolicy['session_minutes']) }}" class="field">
                        <p class="mt-1 text-xs text-surface-soft">After this long the user is signed out and must sign in again.</p>
                    </div>
                </div>

                <div class="space-y-2 text-sm">
                    <label class="flex items-start gap-2">
                        {{-- hidden 0 first: an unchecked box must post allow_remember_me=0, not vanish from the request --}}
                        <input type="hidden" name="allow_remember_me" value="0">
                        <input type="checkbox" name="allow_remember_me" value="1"
                               @checked((bool) old('allow_remember_me', $loginPolicy['allow_remember_me'])) class="mt-0.5 rounded border-surface-line">
                        <span>
                            Offer "Remember me" on the login screen
                            <span class="block text-xs text-surface-soft">
                                Turn OFF to hide the box and refuse it on the server — every user signs in fresh each time.
                            </span>
                        </span>
                    </label>

                    <label class="flex items-start gap-2">
                        <input type="hidden" name="require_change_on_first_login" value="0">
                        <input type="checkbox" name="require_change_on_first_login" value="1"
                               @checked((bool) old('require_change_on_first_login', $loginPolicy['require_change_on_first_login'])) class="mt-0.5 rounded border-surface-line">
                        <span>
                            New logins must choose their own password at first sign-in
                            <span class="block text-xs text-surface-soft">
                                A brand-new or never-changed password is asked to change before anything else can be opened.
                            </span>
                        </span>
                    </label>
                </div>

                <div>
                    <label class="label" for="lp_reason">Change reason (required)</label>
                    <input id="lp_reason" name="reason" type="text" required
                           placeholder="e.g. Tighten sign-in rules for the mill floor"
                           value="{{ old('reason') }}" class="field">
                </div>

                <button type="submit" class="btn-primary">Save login policy</button>
            </form>
        </x-card>
    </div>

    {{-- 8. Plan, Trial & Usage (Phase 28) --}}
    <x-card title="8. Plan, Trial & Usage (x_subscription_plans)" class="mt-6">
        @if (session('error'))
            <p class="mb-3 rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('error') }}</p>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Current plan + assignment --}}
            <div class="space-y-4">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    @if ($companyPlan?->plan)
                        <span class="pill pill-info">{{ $companyPlan->plan->code }} · {{ $companyPlan->plan->name }}</span>
                        @if ($companyPlan->isTrial())
                            <span class="pill {{ $companyPlan->trialExpired() ? 'pill-danger' : 'pill-warning' }}">
                                Trial {{ $companyPlan->trialExpired() ? 'expired' : $companyPlan->daysLeft().' day(s) left' }}
                                @if ($companyPlan->trial_ends_at)
                                    · ends {{ $companyPlan->trial_ends_at->format('d M Y') }}
                                @endif
                            </span>
                        @else
                            <span class="pill">No trial countdown</span>
                        @endif
                        @if ($companyPlan->trialExpired() && $controls['operational_status'] === 'read_only_freeze')
                            <span class="pill pill-danger">Freeze applied: writes refused until a plan is renewed.</span>
                        @endif
                    @else
                        <span class="text-surface-soft">No plan assigned — the company keeps the manual controls above.</span>
                    @endif
                </div>

                @if ($companyPlan?->isTrial())
                    <div class="grid gap-3 rounded-xl border border-surface-line bg-surface-soft/50 p-3 sm:grid-cols-2">
                        <form method="POST" action="{{ route('superadmin.plan.trial.extend', $company) }}" class="space-y-2">
                            @csrf
                            @method('PUT')
                            <p class="text-xs font-bold uppercase tracking-wider text-surface-soft">Extend trial (1–90 days)</p>
                            <div class="flex gap-2">
                                <input name="days" type="number" min="1" max="90" value="14" required class="field !w-24 !py-1.5 text-xs">
                                <input name="reason" type="text" required maxlength="500" placeholder="Extension reason" class="field !py-1.5 text-xs">
                            </div>
                            <button type="submit" class="btn-secondary !py-1.5 text-xs">Extend trial</button>
                        </form>

                        @if (! $companyPlan->trialExpired())
                            <form method="POST" action="{{ route('superadmin.plan.trial.convert', $company) }}" class="space-y-2">
                                @csrf
                                @method('PUT')
                                <p class="text-xs font-bold uppercase tracking-wider text-surface-soft">Convert to paid start</p>
                                <input name="reason" type="text" required maxlength="500" placeholder="Conversion reason" class="field !py-1.5 text-xs">
                                <button type="submit" class="btn-primary !py-1.5 text-xs">Convert trial</button>
                            </form>
                        @endif
                    </div>
                @endif

                @if (! empty($controls['manual_overrides']['modules']) || ! empty($controls['manual_overrides']['limits']))
                    <p class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-300">
                        Manual override wins for:
                        @if (! empty($controls['manual_overrides']['modules']))
                            modules <strong>{{ implode(', ', $controls['manual_overrides']['modules']) }}</strong>
                        @endif
                        @if (! empty($controls['manual_overrides']['limits']))
                            {{ ! empty($controls['manual_overrides']['modules']) ? 'and' : '' }}
                            limits <strong>{{ implode(', ', $controls['manual_overrides']['limits']) }}</strong>
                        @endif
                        — the plan never re-enables or re-quotas a manual setting.
                    </p>
                @endif

                @if ($plans->isEmpty())
                    <p class="text-sm text-surface-soft">No plans defined yet — create one at the bottom of this card first.</p>
                @else
                    <form method="POST" action="{{ route('superadmin.plan.update', $company) }}" class="space-y-4">
                        @csrf
                        @method('PUT')

                        <fieldset class="space-y-2">
                            <legend class="label">Choose a plan</legend>
                            @foreach ($plans as $plan)
                                <label class="flex items-start gap-2 rounded-lg border border-surface-line px-3 py-2 text-sm {{ $plan->is_active ? '' : 'opacity-50' }}">
                                    <input type="radio" name="plan_id" value="{{ $plan->id }}" class="mt-0.5"
                                           @checked(old('plan_id', $companyPlan?->plan_id) == $plan->id)
                                           @disabled(! $plan->is_active)>
                                    <span>
                                        <span class="font-semibold">{{ $plan->code }} · {{ $plan->name }}</span>
                                        @if ($plan->description)
                                            <span class="block text-xs text-surface-soft">{{ $plan->description }}</span>
                                        @endif
                                        <span class="block text-xs text-surface-soft">
                                            Modules: {{ $plan->bundle() === [] ? 'none' : collect($plan->bundle())->map(fn ($on, $key) => ($on ? '✓ ' : '✗ ').$key)->implode(' · ') }}
                                            @if ($plan->quotaLimits() !== [])
                                                — Limits: {{ collect($plan->quotaLimits())->map(fn ($v, $k) => $k.'='.$v)->implode(' · ') }}
                                            @endif
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </fieldset>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="label" for="plan_started_at">Started on</label>
                                <input id="plan_started_at" name="started_at" type="date"
                                       value="{{ old('started_at', $companyPlan?->started_at?->format('Y-m-d')) }}" class="field">
                            </div>
                            <div>
                                <label class="label" for="plan_trial_ends_at">Trial ends (blank = paid plan)</label>
                                <input id="plan_trial_ends_at" name="trial_ends_at" type="date"
                                       value="{{ old('trial_ends_at', $companyPlan?->trial_ends_at?->format('Y-m-d')) }}" class="field">
                            </div>
                        </div>

                        <div>
                            <label class="label" for="plan_notes">Notes</label>
                            <input id="plan_notes" name="notes" type="text" maxlength="500" class="field"
                                   value="{{ old('notes', $companyPlan?->notes) }}" placeholder="e.g. annual contract, 12 seats">
                        </div>

                        <div>
                            <label class="label" for="plan_reason">Change reason (required)</label>
                            <input id="plan_reason" name="reason" type="text" required class="field"
                                   placeholder="e.g. Move to Standard after demo">
                        </div>

                        <button type="submit" class="btn-primary">Save plan & trial</button>
                    </form>
                @endif
            </div>

            {{-- Usage panel --}}
            <div>
                <h3 class="mb-2 text-sm font-semibold">Usage this period</h3>
                <p class="mb-3 text-xs text-surface-soft">Soft warning from {{ \App\Support\SuperAdmin\UsageMeterService::WARNING_PERCENT }}% and a hard refusal at 100% through the existing quota guard — counters are advisory, the live count is the gate.</p>
                <div class="space-y-3">
                    @foreach ($usage as $metric => $row)
                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-medium">{{ $row['label'] }} <span class="text-surface-soft">({{ $row['period'] }})</span></span>
                                <span class="{{ $row['state'] === 'blocked' ? 'text-red-600' : ($row['state'] === 'warning' ? 'text-amber-600' : 'text-surface-soft') }}">
                                    {{ $row['used'] }}{{ $row['limit'] !== null ? ' / '.$row['limit'] : ' / ∞' }}
                                    @if ($row['percent'] !== null) · {{ $row['percent'] }}% @endif
                                </span>
                            </div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface-line">
                                <div class="h-full rounded-full {{ $row['state'] === 'blocked' ? 'bg-red-500' : ($row['state'] === 'warning' ? 'bg-amber-500' : 'bg-emerald-500') }}"
                                     style="width: {{ $row['percent'] ?? 0 }}%"></div>
                            </div>
                            @if ($row['state'] === 'blocked')
                                <p class="mt-1 text-xs text-red-600">Limit reached — new {{ strtolower($row['label']) }} writes are refused.</p>
                            @elseif ($row['state'] === 'warning')
                                <p class="mt-1 text-xs text-amber-600">Close to the plan limit.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Global plan catalogue (create or update by code) --}}
        <div class="mt-6 border-t border-surface-line pt-4">
            <h3 class="mb-2 text-sm font-semibold">Plan catalogue</h3>
            <form method="POST" action="{{ route('superadmin.plans.store') }}" class="space-y-4">
                @csrf

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="plan_code">Code</label>
                        <input id="plan_code" name="code" type="text" required maxlength="40" class="field" placeholder="STANDARD">
                    </div>
                    <div>
                        <label class="label" for="plan_name">Name</label>
                        <input id="plan_name" name="name" type="text" required maxlength="120" class="field" placeholder="Standard">
                    </div>
                    <div>
                        <label class="label" for="plan_sort">Sort order</label>
                        <input id="plan_sort" name="sort_order" type="number" min="0" max="9999" value="0" class="field">
                    </div>
                </div>

                <div>
                    <label class="label" for="plan_description">Description</label>
                    <input id="plan_description" name="description" type="text" maxlength="500" class="field">
                </div>

                <div>
                    <span class="label">Modules in this plan</span>
                    <div class="grid gap-2 sm:grid-cols-4">
                        @foreach ($planModules as $key => $label)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="module_bundle[]" value="{{ $key }}" class="rounded border-surface-line">
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 text-xs text-surface-soft">Unchecked = the plan turns that module off. A manual kill-switch above always wins.</p>
                </div>

                <div>
                    <span class="label">Quotas (blank = unlimited)</span>
                    <div class="grid gap-4 sm:grid-cols-3">
                        @foreach ($planLimitKeys as $limitKey)
                            <div>
                                <label class="label" for="plan_limit_{{ $limitKey }}">{{ str_replace('_', ' ', $limitKey) }}</label>
                                <input id="plan_limit_{{ $limitKey }}" name="limits[{{ $limitKey }}]" type="number" min="0" class="field">
                            </div>
                        @endforeach
                    </div>
                </div>

                <label class="flex items-center gap-2 text-sm">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-surface-line">
                    <span>Active (can be assigned to a company)</span>
                </label>

                <button type="submit" class="btn-secondary">Save plan (create or update by code)</button>
            </form>

            @if ($plans->isNotEmpty())
                <div class="mt-4 overflow-x-auto">
                    <table class="erp-table w-full text-left text-xs">
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Modules on</th>
                                <th>Limits</th>
                                <th>Active</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($plans as $plan)
                                <tr>
                                    <td class="font-mono">{{ $plan->code }}</td>
                                    <td>{{ $plan->name }}</td>
                                    <td>{{ collect($plan->bundle())->filter()->keys()->implode(', ') ?: '—' }}</td>
                                    <td>{{ collect($plan->quotaLimits())->map(fn ($v, $k) => $k.'='.$v)->implode(', ') ?: '—' }}</td>
                                    <td>{{ $plan->is_active ? 'Yes' : 'No' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-card>

    {{-- Immutable x_control_audits trail --}}
    <x-card title="Recent Super-Admin Control Audits" class="mt-6">
        @if ($audits->isEmpty())
            <p class="text-sm text-surface-soft">No Super-Admin control changes recorded for this company yet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table w-full text-left text-xs">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Area</th>
                            <th>Action</th>
                            <th>Actor</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($audits as $audit)
                            <tr>
                                <td class="whitespace-nowrap">{{ $audit->created_at?->format('Y-m-d H:i:s') }}</td>
                                <td><span class="pill pill-info">{{ $audit->control_area }}</span></td>
                                <td>{{ $audit->action }}</td>
                                <td>{{ $audit->actor?->name ?? 'System' }}</td>
                                <td>{{ $audit->reason }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <x-card title="Trash Retention & Permanent JSON Backups" class="mb-6">
        <div class="grid gap-6 lg:grid-cols-2">
            <form method="POST" action="{{ route('superadmin.retention.update', $company) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="erp-label" for="trash_days">Trash retention duration (days)</label>
                    <input id="trash_days" name="trash_days" type="number" min="1" max="3650" required
                           value="{{ old('trash_days', $retentionDays) }}" class="erp-input">
                    <p class="mt-1 text-xs text-surface-soft">
                        Soft-deleted records older than this window with an existing JSON backup are eligible for <code>trash:purge</code>. JSON backup files are kept permanently on disk.
                    </p>
                </div>

                <div>
                    <label class="erp-label" for="retention_reason">Reason for change</label>
                    <input id="retention_reason" name="reason" type="text" required
                           placeholder="e.g. Extend retention window to 60 days per mill policy"
                           class="erp-input">
                </div>

                <button type="submit" class="btn btn-primary">Save retention policy</button>
            </form>

            <div>
                <h3 class="mb-2 text-sm font-semibold text-surface-ink">Saved Permanent JSON Backups ({{ $trashBackups->count() }})</h3>
                @if ($trashBackups->isEmpty())
                    <p class="text-sm text-surface-soft">No permanent trash backups saved yet for this company.</p>
                @else
                    <div class="max-h-60 overflow-y-auto rounded-lg border border-surface-line">
                        <table class="erp-table">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th>File</th>
                                    <th>Saved</th>
                                    <th class="text-right">Download</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($trashBackups as $backup)
                                    <tr>
                                        <td><span class="pill pill-info">{{ $backup['type_label'] }}</span></td>
                                        <td class="font-mono text-xs">{{ $backup['filename'] }}</td>
                                        <td class="text-xs text-surface-soft">{{ $backup['last_modified'] }}</td>
                                        <td class="text-right">
                                            <a href="{{ route('superadmin.backups.download', [$company, 'file' => $backup['relative']]) }}"
                                               class="btn btn-sm btn-secondary">
                                                JSON
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </x-card>

    {{-- 9. Lifecycle: Suspension & Offboarding Export (Phase 30) --}}
    <x-card title="9. Company Lifecycle: Suspension &amp; Offboarding Export" class="mb-6">
        @php($isSuspended = $controls['operational_status'] === 'suspended' || $company->suspended_at !== null)
        <div class="grid gap-6 lg:grid-cols-2">
            <div>
                @if ($isSuspended)
                    <div class="mb-3 rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-300">
                        <strong>Suspended</strong>
                        @if ($company->suspended_at)
                            since {{ $company->suspended_at->format('Y-m-d H:i') }}
                        @endif
                        @if ($company->suspended_reason)
                            — {{ $company->suspended_reason }}
                        @endif
                    </div>
                    <form method="POST" action="{{ route('superadmin.unsuspend', $company) }}" class="space-y-3">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="label" for="unsuspend_reason">Reason to resume (required)</label>
                            <input id="unsuspend_reason" name="reason" type="text" required maxlength="500"
                                   placeholder="e.g. Payment settled, restore access" class="field">
                        </div>
                        <button type="submit" class="btn-primary">Unsuspend company</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('superadmin.suspend', $company) }}" class="space-y-3"
                          data-confirm="Suspend {{ $company->name }}? Sign-ins and writes will be blocked immediately.">
                        @csrf
                        @method('PUT')
                        <div>
                            <label class="label" for="suspend_reason">Suspension reason (required)</label>
                            <input id="suspend_reason" name="reason" type="text" required maxlength="500"
                                   placeholder="e.g. Account offboarding requested" class="field">
                        </div>
                        <button type="submit" class="btn-danger">Suspend company</button>
                    </form>
                @endif
            </div>

            <div class="space-y-3">
                <p class="text-sm font-semibold text-surface-ink">Offboarding JSON Export</p>
                <p class="text-xs text-surface-soft">
                    Downloads a manifest-backed JSON bundle containing {{ $company->name }}'s records across all company-scoped tables (passwords, tokens, sessions and DB credentials excluded). Nothing is deleted.
                </p>
                <a href="{{ route('superadmin.offboard.export', $company) }}" class="btn-secondary inline-flex items-center gap-2">
                    Download offboarding JSON
                </a>
            </div>
        </div>
    </x-card>
</x-app-layout>
