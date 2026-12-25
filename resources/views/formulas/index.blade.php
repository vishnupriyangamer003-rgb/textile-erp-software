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
<x-app-layout title="Formulas">
    <x-page-header
        title="Formulas"
        subtitle="Versioned, unit-aware calculations with saved test cases, effective windows and locked approved versions."
    >
        <x-slot name="actions">
            @can('formulas.create')
                <a href="{{ route('formulas.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New formula
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        Each <x-help-tip term="Effective window" /> decides which approved version resolves on the day you cost a job — outside it the previous approved version still applies.
    </p>

    <x-list-search :term="$term" placeholder="Search formula code, name or description…" label="Search formulas" />

    <x-card :pad="false">
        @if ($formulas->isEmpty() && $term !== '')
            <x-empty
                title="No formulas match '{{ $term }}'"
                description="Check the spelling, or clear the search to see every formula."
                icon="search"
            />
        @elseif ($formulas->isEmpty())
            <x-empty
                title="No formulas yet"
                description="Define consumption rules such as “pieces × 1.8 m of fabric”, then link them to BOM lines."
                icon="function"
            >
                <x-slot name="action">
                    @can('formulas.create')
                        <a href="{{ route('formulas.create') }}" class="btn-primary">New formula</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Product</th>
                        <th>Latest version</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($formulas as $formula)
                        @php($latest = $formula->versions->first())
                        <tr>
                            <td>
                                <a href="{{ route('formulas.show', $formula) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $formula->code }}
                                </a>
                            </td>
                            <td class="font-semibold">{{ $formula->name }}</td>
                            <td class="text-xs text-surface-soft">{{ $formula->type?->name ?? '—' }}</td>
                            <td class="text-xs text-surface-soft">{{ $formula->product?->name ?? 'All products' }}</td>
                            <td class="text-xs">
                                @if ($latest)
                                    v{{ $latest->version_no }}
                                    <span class="text-surface-soft">
                                        @if ($latest->effective_from)
                                            · {{ $latest->effective_from->toDateString() }}
                                            @if ($latest->effective_to)
                                                → {{ $latest->effective_to->toDateString() }}
                                            @endif
                                        @endif
                                    </span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                @if ($latest)
                                    <span @class([
                                        'pill',
                                        'pill-success' => $latest->status === 'approved',
                                        'pill-warning' => $latest->status === 'draft',
                                        'pill-neutral' => $latest->status === 'retired',
                                    ])>{{ ucfirst($latest->status) }}</span>
                                @else
                                    <span class="pill pill-neutral">No version</span>
                                @endif
                                @unless ($formula->is_active)
                                    <span class="pill pill-neutral">Inactive</span>
                                @endunless
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('formulas.show', $formula) }}"
                                       title="View {{ $formula->code }}"
                                       aria-label="View {{ $formula->code }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @can('formulas.update')
                                        @if ($latest && $latest->status === 'draft')
                                            <a href="{{ route('formulas.versions.edit', [$formula, $latest]) }}"
                                               title="Edit draft v{{ $latest->version_no }}"
                                               aria-label="Edit draft v{{ $latest->version_no }}"
                                               class="btn-icon">
                                                <x-icon name="pencil" :size="16" />
                                            </a>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-app-layout>
