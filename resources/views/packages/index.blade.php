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
<x-app-layout title="Packages">
    <x-page-header
        title="Packages"
        subtitle="Physical rolls, bags, boxes, bundles, cones and bales — original and available quantity, full movement journal."
    >
        <x-slot name="actions">
            @can('units.create')
                <a href="{{ route('packages.create') }}"
                   data-modal-form
                   data-modal-title="New package"
                   data-modal-subtitle="A package is a physical roll, bag, box, bundle, cone or bale."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New package
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search code or product…"
                       class="field py-1.5" aria-label="Search packages">
                <select name="status" class="field py-1.5" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach (['open', 'closed', 'rejected'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if (request('q') || request('status'))
                    <a href="{{ route('packages.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($packages->isEmpty())
            <x-empty
                title="No packages yet"
                description="Packages appear here as receipts create rolls, bags and bales for a product."
                icon="box"
            >
                <x-slot name="action">
                    @can('units.create')
                        <a href="{{ route('packages.create') }}"
                           data-modal-form
                           data-modal-title="New package"
                           data-modal-subtitle="A package is a physical roll, bag, box, bundle, cone or bale."
                           class="btn-primary">New package</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Package</th>
                        <th>Product</th>
                        <th>Type</th>
                        <th class="text-right">Original</th>
                        <th class="text-right">Available</th>
                        <th>Status</th>
                        <th>Lineage</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($packages as $package)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $package->package_code }}</td>
                            <td class="font-semibold">{{ $package->product?->name ?: '—' }}</td>
                            <td>{{ $package->packageType?->symbol ?: $package->packageType?->code }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format((float) $package->original_quantity, 6, '.', ''), '0'), '.') }} {{ $package->stockUnit?->symbol }}</td>
                            <td class="num font-semibold">{{ rtrim(rtrim(number_format((float) $package->available_quantity, 6, '.', ''), '0'), '.') }} {{ $package->stockUnit?->symbol }}</td>
                            <td>
                                @if ($package->status === 'open')
                                    <span class="pill pill-success">Open</span>
                                @elseif ($package->status === 'rejected')
                                    <span class="pill pill-danger">Rejected</span>
                                @else
                                    <span class="pill pill-neutral">Closed</span>
                                @endif
                            </td>
                            <td class="text-surface-soft">
                                @if ($package->parent_package_id)
                                    <span class="pill pill-info">{{ $package->lineage ?: 'split' }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('units.view')
                                        <a href="{{ route('packages.show', $package) }}"
                                           title="View {{ $package->package_code }}"
                                           aria-label="View {{ $package->package_code }}"
                                           class="btn-icon">
                                            <x-icon name="eye" :size="16" />
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $packages->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
