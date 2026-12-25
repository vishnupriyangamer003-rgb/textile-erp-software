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
<x-app-layout title="Super-Admin Control Plane">
    <x-page-header
        title="Super-Admin Control Plane"
        subtitle="Customize business modes (B2B/Mill/Job-Work), module kill-switches, tenant limits, and formal rule overrides per company (stored in x_* control tables)."
    >
        <x-slot name="actions">
            <a href="{{ route('superadmin.activity') }}" class="btn-secondary">Activity log</a>
            <a href="{{ route('dashboard') }}" class="btn-secondary">Open Main ERP</a>
        </x-slot>
    </x-page-header>

    @php
        $saTotalCompanies = $companies->count();
        $saActiveCompanies = $companies->filter(fn ($row) => ($row['controls']['operational_status'] ?? 'active') === 'active')->count();
        $saRestrictedCompanies = $saTotalCompanies - $saActiveCompanies;
        $saAvgModules = $saTotalCompanies > 0
            ? round($companies->avg(fn ($row) => collect($row['controls']['modules'] ?? [])->where('is_enabled', true)->count()), 1)
            : 0;
    @endphp

    {{-- LeaseFlow-inspired Super-Admin KPI Strip --}}
    <div class="mb-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="sa-kpi-card erp-card p-4">
            <div class="text-xs font-medium text-surface-soft">Total Companies</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-bold tracking-tight text-surface-ink">{{ $saTotalCompanies }}</span>
                <span class="text-xs text-surface-soft">tenants</span>
            </div>
        </div>
        <div class="sa-kpi-card erp-card p-4">
            <div class="text-xs font-medium text-surface-soft">Active Mills</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-bold tracking-tight text-surface-ink">{{ $saActiveCompanies }}</span>
                <span class="text-xs font-medium text-emerald-600 dark:text-emerald-400">operational</span>
            </div>
        </div>
        <div class="sa-kpi-card erp-card p-4">
            <div class="text-xs font-medium text-surface-soft">Frozen / Suspended</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-bold tracking-tight text-surface-ink">{{ $saRestrictedCompanies }}</span>
                <span class="text-xs text-surface-soft">restricted</span>
            </div>
        </div>
        <div class="sa-kpi-lime rounded-3xl p-4">
            <div class="sa-kpi-label text-xs font-semibold">Avg Live Modules</div>
            <div class="mt-2 flex items-baseline justify-between">
                <span class="text-2xl font-bold tracking-tight">{{ $saAvgModules }}</span>
                <span class="sa-kpi-meta text-xs font-semibold">per company</span>
            </div>
        </div>
    </div>

    {{-- Companies & Branches Category Filter --}}
    <x-card class="mb-5">
        <form method="GET" action="{{ route('superadmin.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label class="label" for="sa_q">Search Company / Branch</label>
                <input id="sa_q" name="q" type="search" value="{{ $filters['q'] }}"
                       placeholder="Name or code…" class="field">
            </div>

            <div>
                <label class="label" for="sa_branch_id">Filter by Branch</label>
                <select id="sa_branch_id" name="branch_id" class="field">
                    <option value="">All branches</option>
                    @foreach ($allBranches as $branch)
                        <option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>
                            {{ $branch->code }} — {{ $branch->name }} ({{ $branch->company?->code }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="label" for="sa_mode">Business Mode</label>
                <select id="sa_mode" name="business_mode" class="field">
                    <option value="">All modes</option>
                    @foreach ($businessModes as $key => $label)
                        <option value="{{ $key }}" @selected($filters['business_mode'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="label" for="sa_status">Status</label>
                <select id="sa_status" name="operational_status" class="field">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $key => $label)
                        <option value="{{ $key }}" @selected($filters['operational_status'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="btn-primary flex-1 justify-center">Filter</button>
                <a href="{{ route('superadmin.index') }}" class="btn-secondary">Clear</a>
            </div>
        </form>
    </x-card>

    @if ($companies->isEmpty())
        <x-empty title="No matching companies" description="Try clearing your branch/mode filters or create a company in Organisation first." icon="shield" />
    @else
        <div class="erp-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="erp-table w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Company</th>
                            <th>Branches</th>
                            <th>Business Mode</th>
                            <th>Status</th>
                            <th>Active Modules</th>
                            <th>Key Limits</th>
                            <th class="text-right">Controls</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($companies as $row)
                            @php
                                $company = $row['company'];
                                $controls = $row['controls'];
                                $status = $controls['operational_status'];
                                $mode = $controls['business_mode'];
                            @endphp
                            <tr>
                                <td>
                                    <div class="font-semibold text-surface-ink">{{ $company->name }}</div>
                                    <div class="text-xs text-surface-soft">{{ $company->code }}</div>
                                </td>
                                <td>
                                    @if ($company->branches->isEmpty())
                                        <span class="text-xs text-surface-soft">No branches</span>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($company->branches as $branch)
                                                <span class="pill pill-neutral" title="{{ $branch->name }}">
                                                    {{ $branch->code }} · {{ $branch->name }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="pill pill-info">{{ $businessModes[$mode] ?? $mode }}</span>
                                </td>
                                <td>
                                    <span @class([
                                        'pill',
                                        'pill-success' => $status === 'active',
                                        'pill-warning' => $status === 'read_only_freeze',
                                        'pill-danger' => $status === 'suspended',
                                    ])>{{ $statuses[$status] ?? $status }}</span>
                                </td>
                                <td>
                                    <span class="font-semibold text-surface-ink">{{ $row['enabled_modules'] }}</span> / {{ $row['total_modules'] }} enabled
                                </td>
                                <td class="text-xs text-surface-soft">
                                    Branches: {{ $controls['limits']['max_branches'] ?? '∞' }} ·
                                    Godowns: {{ $controls['limits']['max_godowns'] ?? '∞' }} ·
                                    Products: {{ $controls['limits']['max_products'] ?? '∞' }}
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    <a href="{{ route('superadmin.studio.show', $company) }}" class="btn-primary inline-flex items-center gap-1.5">
                                        <x-icon name="sliders" :size="15" />
                                        <span>Software Studio</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- One-step Company Provisioning (PLAN Phase 30.1) --}}
    <x-card title="Provision new company" class="mt-5" x-data="{ openProvision: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <p class="max-w-2xl text-xs text-surface-soft">
                Onboard a brand-new tenant in one atomic step: creates the company, business profile, first admin login (temporary password, change forced), optional subscription plan/trial, and starter UI theme.
            </p>
            <button type="button" class="btn-primary" @click="openProvision = ! openProvision">
                <span x-show="! openProvision">+ Provision new company</span>
                <span x-show="openProvision" x-cloak>Hide provisioning form</span>
            </button>
        </div>

        <form method="POST" action="{{ route('superadmin.companies.provision') }}" x-show="openProvision" x-cloak class="mt-5 space-y-4 border-t border-surface-line pt-4">
            @csrf

            @if ($errors->any())
                <div class="rounded-lg border border-rose-300 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-300">
                    <ul class="list-inside list-disc space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label" for="prov_name">Company name</label>
                    <input id="prov_name" name="name" type="text" required maxlength="120" value="{{ old('name') }}" placeholder="e.g. Kaveri Spinning Mills" class="field">
                </div>
                <div>
                    <label class="label" for="prov_code">Company code (optional)</label>
                    <input id="prov_code" name="code" type="text" maxlength="32" value="{{ old('code') }}" placeholder="Auto-generated if blank" class="field">
                </div>
                <div>
                    <label class="label" for="prov_mode">Business mode</label>
                    <select id="prov_mode" name="business_mode" class="field">
                        @foreach ($businessModes as $key => $label)
                            <option value="{{ $key }}" @selected(old('business_mode', 'standard_mill') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="prov_theme">Starter UI theme (optional)</label>
                    <select id="prov_theme" name="theme_preset" class="field">
                        <option value="">Default theme</option>
                        @foreach ($themePresets as $preset)
                            <option value="{{ $preset }}" @selected(old('theme_preset') === $preset)>{{ ucfirst(str_replace('_', ' ', $preset)) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="label" for="prov_admin_name">First admin name</label>
                    <input id="prov_admin_name" name="admin_name" type="text" required maxlength="120" value="{{ old('admin_name') }}" placeholder="e.g. Karthik M" class="field">
                </div>
                <div>
                    <label class="label" for="prov_admin_email">First admin email</label>
                    <input id="prov_admin_email" name="admin_email" type="email" required maxlength="191" value="{{ old('admin_email') }}" placeholder="admin@kaverimills.com" class="field">
                </div>
                <div>
                    <label class="label" for="prov_plan">Plan (optional)</label>
                    <select id="prov_plan" name="plan_id" class="field">
                        <option value="">No plan assigned</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected(old('plan_id') == $plan->id)>{{ $plan->code }} · {{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="prov_trial">Trial days (1–90, optional)</label>
                    <input id="prov_trial" name="trial_days" type="number" min="1" max="90" value="{{ old('trial_days') }}" placeholder="e.g. 14" class="field">
                </div>
            </div>

            <div>
                <label class="label" for="prov_reason">Provisioning reason (required)</label>
                <input id="prov_reason" name="reason" type="text" required maxlength="500" value="{{ old('reason') }}" placeholder="e.g. New onboarding contract signed" class="field">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary">Create company &amp; admin</button>
            </div>
        </form>
    </x-card>

    {{-- One-click maintenance (PLAN Phase 20.2) --}}
    <x-card title="Maintenance" class="mt-5">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="max-w-2xl">
                <p class="text-sm font-semibold text-surface-ink">One-click cache clear</p>
                <p class="text-xs text-surface-soft">
                    If the software feels slow or a Super-Admin change looks stale, flush every cached setting:
                    control rules, Software Studio menus and Print Templates are re-read from the database immediately.
                    Your sign-in and every user session are kept — nothing is queued, deleted or logged out.
                </p>
            </div>
            <form method="POST" action="{{ route('superadmin.cache.clear') }}"
                  data-confirm="Clear all cached settings now? Every Super-Admin setting will be re-read from the database. You stay signed in.">
                @csrf
                <button type="submit" class="btn-secondary">Clear cache now</button>
            </form>
        </div>
    </x-card>
</x-app-layout>
