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
<x-app-layout title="System Health & Status">
    <x-page-header
        title="System Health & Status"
        subtitle="Live read-only diagnostics for PHP runtime, database connectivity, migrations, cache/queue drivers, storage symlink, and disk space."
    >
        <x-slot name="actions">
            <a href="{{ route('superadmin.index') }}" class="btn-secondary">All companies</a>
        </x-slot>
    </x-page-header>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-6">
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Database</p>
            <p class="mt-1 text-lg font-bold {{ $checks['db_ok'] ? 'text-emerald-600' : 'text-rose-600' }}">
                {{ $checks['db_ok'] ? 'Connected' : 'Unreachable' }}
            </p>
            <p class="mt-0.5 text-xs text-surface-soft">Driver: {{ $checks['db_connection'] }}</p>
        </div>

        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Migrations</p>
            <p class="mt-1 text-lg font-bold {{ $checks['migrations_pending'] === 0 ? 'text-emerald-600' : 'text-amber-600' }}">
                {{ $checks['migrations_ran'] }} / {{ $checks['migrations_files'] }} Ran
            </p>
            <p class="mt-0.5 text-xs text-surface-soft">{{ $checks['migrations_pending'] }} pending</p>
        </div>

        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Runtime</p>
            <p class="mt-1 text-lg font-bold text-surface-ink">PHP {{ $checks['php_version'] }}</p>
            <p class="mt-0.5 text-xs text-surface-soft">Laravel {{ $checks['laravel_version'] }} ({{ $checks['environment'] }})</p>
        </div>

        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Storage & Disk</p>
            <p class="mt-1 text-lg font-bold text-surface-ink">
                {{ $checks['disk_free_gb'] !== null ? $checks['disk_free_gb'] . ' GB free' : 'Unknown' }}
            </p>
            <p class="mt-0.5 text-xs text-surface-soft">
                Public symlink: {{ $checks['storage_linked'] ? 'Ready' : 'Missing' }}
            </p>
        </div>
    </div>

    <x-card title="Driver & Infrastructure Summary">
        <div class="grid gap-4 sm:grid-cols-3 text-sm">
            <div class="rounded-lg border border-surface-line p-3">
                <p class="text-xs uppercase tracking-wider text-surface-soft">Cache Driver</p>
                <p class="mt-1 font-mono font-semibold text-surface-ink">{{ $checks['cache_driver'] }}</p>
            </div>
            <div class="rounded-lg border border-surface-line p-3">
                <p class="text-xs uppercase tracking-wider text-surface-soft">Session Driver</p>
                <p class="mt-1 font-mono font-semibold text-surface-ink">{{ $checks['session_driver'] }}</p>
            </div>
            <div class="rounded-lg border border-surface-line p-3">
                <p class="text-xs uppercase tracking-wider text-surface-soft">Queue Driver</p>
                <p class="mt-1 font-mono font-semibold text-surface-ink">{{ $checks['queue_driver'] }}</p>
                <p class="mt-1 text-xs text-surface-soft">
                    Pending: {{ $checks['queue_pending_jobs'] ?? 'N/A' }} · Failed:
                    <span class="{{ ($checks['queue_failed_jobs'] ?? 0) > 0 ? 'font-semibold text-rose-600' : '' }}">
                        {{ $checks['queue_failed_jobs'] ?? 'N/A' }}
                    </span>
                </p>
            </div>
        </div>
    </x-card>
</x-app-layout>
