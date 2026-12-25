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
<x-app-layout title="Bill of materials">
    <x-page-header
        title="Bill of materials"
        subtitle="Versioned recipes: fixed or formula-driven components, multi-level explosions, substitutions and effective windows."
    >
        <x-slot name="actions">
            @can('bom.create')
                <a href="{{ route('bom.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New BOM
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        An <x-help-tip term="BOM explosion" /> breaks a bill down into every raw material, quantity and unit an order will need — costed with or without substitutions.
    </p>

    @include('formulas._tabs')

    <x-list-search :term="$term" placeholder="Search BOM code, name or description…" label="Search bills of materials" />

    <x-card :pad="false">
        @if ($boms->isEmpty() && $term !== '')
            <x-empty
                title="No BOMs match '{{ $term }}'"
                description="Check the spelling, or clear the search to see every bill of materials."
                icon="search"
            />
        @elseif ($boms->isEmpty())
            <x-empty
                title="No BOMs yet"
                description="Describe what a finished product is made of — then explode it to see every material requirement."
                icon="box"
            >
                <x-slot name="action">
                    @can('bom.create')
                        <a href="{{ route('bom.create') }}" class="btn-primary">New BOM</a>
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
                        <th>Product</th>
                        <th>Latest version</th>
                        <th>Components</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($boms as $bom)
                        @php($latest = $bom->versions->first())
                        <tr>
                            <td>
                                <a href="{{ route('bom.show', $bom) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $bom->code }}
                                </a>
                            </td>
                            <td class="font-semibold">{{ $bom->name }}</td>
                            <td class="text-xs">
                                {{ $bom->product?->name ?? '—' }}
                                @if ($bom->variant)
                                    <span class="text-surface-soft">· {{ $bom->variant->sku }}</span>
                                @else
                                    <span class="text-surface-soft">· product level</span>
                                @endif
                            </td>
                            <td class="text-xs">
                                @if ($latest)
                                    v{{ $latest->version_no }}
                                    <span class="text-surface-soft">
                                        {{ $latest->base_quantity }} {{ $latest->yieldUnit?->code }}
                                        @if ($latest->effective_from)
                                            · {{ $latest->effective_from->toDateString() }}
                                        @endif
                                    </span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $latest?->items->count() ?? 0 }}</td>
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
                                @unless ($bom->is_active)
                                    <span class="pill pill-neutral">Inactive</span>
                                @endunless
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('bom.show', $bom) }}"
                                       title="View {{ $bom->code }}"
                                       aria-label="View {{ $bom->code }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @can('bom.update')
                                        @if ($latest && $latest->status === 'draft')
                                            <a href="{{ route('bom.versions.edit', [$bom, $latest]) }}"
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
