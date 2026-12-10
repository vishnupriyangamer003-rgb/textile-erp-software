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
                                    <div class="inline-flex items-center gap-2">
                                        <a href="{{ route('superadmin.studio.show', $company) }}" class="btn-secondary">
                                            Software Studio
                                        </a>
                                        <a href="{{ route('superadmin.templates.show', $company) }}" class="btn-secondary">
                                            Print Templates
                                        </a>
                                        <a href="{{ route('superadmin.show', $company) }}" class="btn-secondary">
                                            Configure
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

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
