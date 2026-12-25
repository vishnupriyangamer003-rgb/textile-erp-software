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
<x-app-layout title="Goods receipts (GRN)">
    <x-page-header
        title="Goods receipts (GRN)"
        subtitle="Receive stock against approved POs or standalone deliveries, with split godown allocations, quality holds, and package birth."
    >
        <x-slot name="actions">
            @can('purchase.create')
                <a href="{{ route('purchase.grns.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New goods receipt
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        Each <x-help-tip term="GRN" /> records what arrived, what was accepted and what went to quality hold — package birth happens right here.
    </p>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search GRN, PO, challan or supplier…"
                       class="field max-w-xs py-1.5" aria-label="Search goods receipts">
                <select name="status" class="field max-w-xs py-1.5" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $status !== '')
                    <a href="{{ route('purchase.grns.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($grns->isEmpty())
            <x-empty
                title="No goods receipts yet"
                description="Create a GRN from an approved purchase order or record a standalone receipt to post stock into godowns."
                icon="cart"
            >
                <x-slot name="action">
                    @can('purchase.create')
                        <a href="{{ route('purchase.grns.create') }}" class="btn-primary">New goods receipt</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>GRN number</th>
                        <th>Source PO</th>
                        <th>Supplier</th>
                        <th>Receipt date</th>
                        <th>Challan / Vehicle</th>
                        <th>Lines</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($grns as $grn)
                        <tr>
                            <td>
                                <a href="{{ route('purchase.grns.show', $grn) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $grn->grn_number }}
                                </a>
                            </td>
                            <td class="font-mono text-xs">
                                @if ($grn->purchaseOrder)
                                    <a href="{{ route('purchase.orders.show', $grn->purchaseOrder) }}" class="text-surface-ink hover:underline">
                                        {{ $grn->purchaseOrder->po_number }}
                                    </a>
                                @else
                                    <span class="text-surface-soft">Standalone</span>
                                @endif
                            </td>
                            <td class="font-semibold">
                                {{ $grn->supplier?->name }}
                                <span class="ml-1 font-mono text-xs font-normal text-surface-soft">{{ $grn->supplier?->code }}</span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $grn->receipt_date?->format('d M Y') }}</td>
                            <td class="text-xs text-surface-soft">
                                {{ collect([$grn->supplier_challan_no, $grn->vehicle_no])->filter()->implode(' · ') ?: '—' }}
                            </td>
                            <td>{{ $grn->items_count }}</td>
                            <td>
                                <span @class(['pill', 'pill-success' => $grn->status === 'posted', 'pill-neutral' => $grn->status === 'draft'])>
                                    {{ ucfirst($grn->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('purchase.grns.show', $grn) }}"
                                       title="View {{ $grn->grn_number }}"
                                       aria-label="View {{ $grn->grn_number }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @if ($grn->status === 'draft')
                                        @can('purchase.delete')
                                            <form method="post" action="{{ route('purchase.grns.destroy', $grn) }}"
                                                  data-confirm="Delete draft GRN {{ $grn->grn_number }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Delete {{ $grn->grn_number }}"
                                                        aria-label="Delete {{ $grn->grn_number }}"
                                                        class="btn-icon-danger">
                                                    <x-icon name="trash" :size="16" />
                                                </button>
                                            </form>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $grns->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
