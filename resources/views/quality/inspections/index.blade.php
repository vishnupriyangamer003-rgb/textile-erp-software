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
<x-app-layout title="Inspections">
    <x-page-header
        title="Quality inspections"
        subtitle="One record per lot: what was measured, against which standard, and the verdict that decides pass, fail or hold."
    >
        <x-slot name="actions">
            @can('quality.create')
                <a href="{{ route('quality.inspections.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New inspection
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search number, batch, product or GRN…"
                       class="field max-w-xs py-1.5" aria-label="Search inspections">
                <select name="status" class="field max-w-xs py-1.5" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <select name="result" class="field max-w-xs py-1.5" aria-label="Filter by result">
                    <option value="">All results</option>
                    @foreach ($results as $rs)
                        <option value="{{ $rs }}" @selected($result === $rs)>{{ ucfirst($rs) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $status !== '' || $result !== '')
                    <a href="{{ route('quality.inspections.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($inspections->isEmpty())
            <x-empty
                title="No inspections yet"
                description="Open an inspection against a receipt, a line, a package or a batch reference to start recording readings."
                icon="shield"
            >
                <x-slot name="action">
                    @can('quality.create')
                        <a href="{{ route('quality.inspections.create') }}" class="btn-primary">New inspection</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Inspection</th>
                        <th>Standard</th>
                        <th>Lot / receipt</th>
                        <th>Product</th>
                        <th>Inspected</th>
                        <th>Accepted / Rejected / Held</th>
                        <th>Status</th>
                        <th>Result</th>
                        <th class="text-right">Actions</th>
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
                                @if ($inspection->standard)
                                    <a href="{{ route('quality.standards.show', $inspection->standard) }}" class="hover:underline">
                                        {{ $inspection->standard->code }}
                                    </a>
                                @else
                                    <span>—</span>
                                @endif
                            </td>
                            <td class="text-xs">
                                @if ($inspection->goodsReceipt)
                                    <a href="{{ route('purchase.grns.show', $inspection->goodsReceipt) }}" class="text-surface-ink hover:underline">
                                        {{ $inspection->goodsReceipt->grn_number }}
                                    </a>
                                    @if ($inspection->goodsReceiptItem)
                                        <span class="text-surface-soft">line {{ $inspection->goodsReceiptItem->line_no }}</span>
                                    @endif
                                @else
                                    <span class="text-surface-soft">{{ $inspection->lot_reference ?? '—' }}</span>
                                @endif
                            </td>
                            <td class="text-xs">{{ $inspection->product?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">
                                {{ rtrim(rtrim(number_format((float) $inspection->inspected_quantity, 6, '.', ''), '0'), '.') }}
                                {{ $inspection->unit?->code }}
                            </td>
                            <td class="whitespace-nowrap font-mono text-xs">
                                {{ rtrim(rtrim(number_format((float) $inspection->accepted_quantity, 6, '.', ''), '0'), '.') }}
                                /
                                {{ rtrim(rtrim(number_format((float) $inspection->rejected_quantity, 6, '.', ''), '0'), '.') }}
                                /
                                {{ rtrim(rtrim(number_format((float) $inspection->held_quantity, 6, '.', ''), '0'), '.') }}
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
                            <td>
                                <div class="flex items-center justify-end">
                                    <a href="{{ route('quality.inspections.show', $inspection) }}"
                                       title="View {{ $inspection->inspection_number }}"
                                       aria-label="View {{ $inspection->inspection_number }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $inspections->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
