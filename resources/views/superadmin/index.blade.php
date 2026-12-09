<x-app-layout title="Super-Admin Control Plane">
    <x-page-header
        title="Super-Admin Control Plane"
        subtitle="Customize business modes (B2B/Mill/Job-Work), module kill-switches, tenant limits, and formal rule overrides per company (stored in x_* control tables)."
    />

    @if ($companies->isEmpty())
        <x-empty title="No companies yet" description="Create a company in Organisation first, then configure its Super-Admin controls here." icon="shield" />
    @else
        <div class="erp-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="erp-table w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th>Company</th>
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
                                <td class="text-right">
                                    <a href="{{ route('superadmin.show', $company) }}" class="btn-secondary">
                                        Configure
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-app-layout>
