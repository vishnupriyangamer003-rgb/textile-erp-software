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
<x-app-layout title="Quality standards">
    <x-page-header
        title="Quality standards"
        subtitle="The criteria an inspection is measured against — scoped to every product, a product type, a single item or one receipt."
    >
        <x-slot name="actions">
            @can('quality.create')
                <a href="{{ route('quality.standards.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New standard
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    <x-list-search :term="$term" placeholder="Search standard code, name or description…" label="Search quality standards" />

    <x-card :pad="false">
        @if ($standards->isEmpty() && $term !== '')
            <x-empty
                title="No standards match '{{ $term }}'"
                description="Check the spelling, or clear the search to see every standard."
                icon="search"
            />
        @elseif ($standards->isEmpty())
            <x-empty
                title="No quality standards yet"
                description="Define what “good” means per product type, item or receipt, then point inspections at it."
                icon="shield"
            >
                <x-slot name="action">
                    @can('quality.create')
                        <a href="{{ route('quality.standards.create') }}" class="btn-primary">New standard</a>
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
                        <th>Applies to</th>
                        <th>Stage</th>
                        <th>Criteria</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($standards as $standard)
                        <tr>
                            <td>
                                <a href="{{ route('quality.standards.show', $standard) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $standard->code }}
                                </a>
                            </td>
                            <td class="font-semibold">
                                {{ $standard->name }}
                                @if ($standard->description)
                                    <span class="ml-1 text-xs font-normal text-surface-soft">{{ \Illuminate\Support\Str::limit($standard->description, 60) }}</span>
                                @endif
                            </td>
                            <td class="text-xs">
                                <span class="pill pill-neutral">{{ $appliesLabels[$standard->applies_to] ?? $standard->applies_to }}</span>
                                <span class="ml-1 text-surface-soft">
                                    @if ($standard->applies_to === 'product_type')
                                        {{ $standard->productType?->name }}
                                    @elseif ($standard->applies_to === 'product')
                                        {{ $standard->product?->name }}
                                    @elseif ($standard->applies_to === 'receipt')
                                        {{ $standard->goodsReceipt?->grn_number }}
                                    @else
                                        all products
                                    @endif
                                </span>
                            </td>
                            <td class="text-xs text-surface-soft">{{ $stageLabels[$standard->inspection_stage] ?? $standard->inspection_stage }}</td>
                            <td>{{ $standard->criteria_count }}</td>
                            <td>
                                <span @class(['pill', 'pill-success' => $standard->is_active, 'pill-neutral' => ! $standard->is_active])>
                                    {{ $standard->is_active ? 'Active' : 'Retired' }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('quality.standards.show', $standard) }}"
                                       title="View {{ $standard->code }}"
                                       aria-label="View {{ $standard->code }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @can('quality.update')
                                        <a href="{{ route('quality.standards.edit', $standard) }}"
                                           title="Edit {{ $standard->code }}"
                                           aria-label="Edit {{ $standard->code }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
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
