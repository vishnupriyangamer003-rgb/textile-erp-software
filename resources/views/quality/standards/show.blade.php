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
@php
    $appliesLabels = [
        'all' => 'Every product',
        'product_type' => 'Product type',
        'product' => 'Item',
        'receipt' => 'Receipt',
    ];
    $stageLabels = [
        'receipt' => 'Incoming / receipt',
        'in_process' => 'In process',
        'final' => 'Final',
    ];
@endphp

<x-app-layout :title="$standard->code.' — '.$standard->name">
    <x-page-header
        :title="$standard->code.' — '.$standard->name"
        :subtitle="$standard->description"
    >
        <x-slot name="actions">
            @can('quality.update')
                <a href="{{ route('quality.standards.edit', $standard) }}" class="btn-secondary">
                    <x-icon name="pencil" :size="16" /> Edit
                </a>
            @endcan
            @can('quality.create')
                <a href="{{ route('quality.inspections.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New inspection
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    <x-next-action
        message="This standard sets the acceptance criteria used by incoming and final checks. Run an inspection against it, then release, rework or reject anything it holds."
        :action-label="auth()->user()?->can('quality.create') ? 'New inspection' : null"
        :action-url="auth()->user()?->can('quality.create') ? route('quality.inspections.create') : null"
        tone="info"
    />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-card title="Criteria">
                @if ($standard->criteria->isEmpty())
                    <x-empty title="No criteria yet" description="Add the measurables this standard checks." icon="ruler" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>#</th>
                                <th>Criterion</th>
                                <th>Type</th>
                                <th>Unit</th>
                                <th>Band</th>
                                <th>Mandatory</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($standard->criteria as $index => $criterion)
                                <tr>
                                    <td class="text-xs text-surface-soft">{{ $index + 1 }}</td>
                                    <td class="font-semibold">
                                        {{ $criterion->name }}
                                        @if ($criterion->help_text)
                                            <span class="block text-xs font-normal text-surface-soft">{{ $criterion->help_text }}</span>
                                        @endif
                                    </td>
                                    <td class="text-xs text-surface-soft">{{ $criterion->data_type }}</td>
                                    <td class="text-xs text-surface-soft">{{ $criterion->unit?->code ?? '—' }}</td>
                                    <td class="font-mono text-xs">
                                        @if ($criterion->isNumeric())
                                            {{ $criterion->min_value ?? '−∞' }} … {{ $criterion->max_value ?? '+∞' }}
                                        @else
                                            <span class="text-surface-soft">no band</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span @class(['pill', 'pill-success' => $criterion->is_mandatory, 'pill-neutral' => ! $criterion->is_mandatory])>
                                            {{ $criterion->is_mandatory ? 'Required' : 'Optional' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            <x-card title="Inspections against this standard" class="mt-6" :pad="false">
                @if ($inspections->isEmpty())
                    <x-empty title="No inspections yet" description="Open an inspection and pick this standard to start measuring." icon="history" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Inspection</th>
                                <th>Lot / receipt</th>
                                <th>Product</th>
                                <th>Inspected</th>
                                <th>Status</th>
                                <th>Result</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($inspections as $inspection)
                                <tr>
                                    <td>
                                        <a href="{{ route('quality.inspections.show', $inspection) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                            {{ $inspection->inspection_number }}
                                        </a>
                                    </td>
                                    <td class="text-xs text-surface-soft">
                                        @if ($inspection->goodsReceipt)
                                            <a href="{{ route('purchase.grns.show', $inspection->goodsReceipt) }}" class="hover:underline">
                                                {{ $inspection->goodsReceipt->grn_number }}
                                            </a>
                                        @else
                                            {{ $inspection->lot_reference ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="text-xs">{{ $inspection->product?->name ?? '—' }}</td>
                                    <td class="text-xs text-surface-soft">
                                        {{ rtrim(rtrim(number_format((float) $inspection->inspected_quantity, 6, '.', ''), '0'), '.') }}
                                        {{ $inspection->unit?->code }}
                                    </td>
                                    <td>
                                        <span @class(['pill', 'pill-success' => $inspection->status === 'completed', 'pill-neutral' => $inspection->status === 'draft'])>
                                            {{ ucfirst($inspection->status) }}
                                        </span>
                                    </td>
                                    <td>
                                        <span @class([
                                            'pill',
                                            'pill-success' => $inspection->result === 'pass',
                                            'pill-danger' => $inspection->result === 'fail',
                                            'pill-warning' => $inspection->result === 'hold',
                                            'pill-neutral' => in_array($inspection->result, ['pending', null], true),
                                        ])>
                                            {{ ucfirst($inspection->result ?? 'pending') }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>

        <div>
            <x-card title="Scope">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Applies to</dt>
                        <dd class="text-right font-semibold">{{ $appliesLabels[$standard->applies_to] ?? $standard->applies_to }}</dd>
                    </div>

                    @if ($standard->applies_to === 'product_type')
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-surface-soft">Product type</dt>
                            <dd class="text-right font-semibold">{{ $standard->productType?->name ?? '—' }}</dd>
                        </div>
                    @elseif ($standard->applies_to === 'product')
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-surface-soft">Item</dt>
                            <dd class="text-right font-semibold">{{ $standard->product?->name ?? '—' }}</dd>
                        </div>
                    @elseif ($standard->applies_to === 'receipt')
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-surface-soft">Receipt</dt>
                            <dd class="text-right font-semibold">
                                @if ($standard->goodsReceipt)
                                    <a href="{{ route('purchase.grns.show', $standard->goodsReceipt) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                                        {{ $standard->goodsReceipt->grn_number }}
                                    </a>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    @endif

                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Stage</dt>
                        <dd class="text-right font-semibold">{{ $stageLabels[$standard->inspection_stage] ?? $standard->inspection_stage }}</dd>
                    </div>

                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Branch</dt>
                        <dd class="text-right font-semibold">{{ $standard->branch?->name ?? 'All branches' }}</dd>
                    </div>

                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Status</dt>
                        <dd>
                            <span @class(['pill', 'pill-success' => $standard->is_active, 'pill-neutral' => ! $standard->is_active])>
                                {{ $standard->is_active ? 'Active' : 'Retired' }}
                            </span>
                        </dd>
                    </div>
                </dl>
            </x-card>

            <x-card title="How readings are judged" class="mt-6">
                <p class="text-sm text-surface-soft">
                    Each criterion is snapshotted onto the result row the moment a reading is taken —
                    name, unit and band — so editing this standard later can never change what a past
                    inspection decided. A mandatory criterion without a reading blocks sign-off, and a
                    passing verdict is refused while any measured criterion sits outside its band.
                </p>
            </x-card>
        </div>
    </div>
</x-app-layout>
