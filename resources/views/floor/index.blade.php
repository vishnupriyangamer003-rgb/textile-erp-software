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
<x-app-layout title="Shop-floor console">
    <x-page-header
        title="Shop-floor console"
        subtitle="Scan any roll or order number, jump straight to daily floor actions, or inspect open queues."
    />

    {{-- Scan / Lookup Barcode Box --}}
    <x-card title="Scan or enter barcode / document number" class="mb-6">
        <form method="get" action="{{ route('floor.lookup') }}" class="flex flex-col gap-3 sm:flex-row">
            <input
                type="text"
                name="code"
                class="field flex-1 text-base font-mono uppercase"
                placeholder="Scan or type e.g. B-0001, PO-000001, GRN-000001, MO-000001, SO-000001…"
                autofocus
                required
            >
            <button type="submit" class="btn-primary px-6 py-3 text-sm font-semibold">Open record</button>
        </form>
    </x-card>

    {{-- 5 Glove-Friendly Quick Floor Actions --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        @can('purchase.create')
            <a href="{{ route('purchase.grns.create') }}"
               class="flex flex-col justify-between rounded-xl border border-surface-line bg-surface-card p-4 transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-xs font-bold uppercase tracking-wide text-indigo-600 dark:text-indigo-400">1. Store</span>
                <span class="mt-2 text-base font-bold text-surface-ink">Receive Delivery</span>
                <span class="mt-1 text-xs text-surface-soft">Create a new GRN from PO</span>
            </a>
        @endcan

        @can('quality.view')
            <a href="{{ route('quality.holds.index') }}"
               class="flex flex-col justify-between rounded-xl border border-surface-line bg-surface-card p-4 transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-xs font-bold uppercase tracking-wide text-amber-600 dark:text-amber-400">2. Quality</span>
                <span class="mt-2 text-base font-bold text-surface-ink">Check Quality Hold</span>
                <span class="mt-1 text-xs text-surface-soft">Release, rework, or reject holds</span>
            </a>
        @endcan

        @can('production.view')
            <a href="{{ route('production.orders.index') }}"
               class="flex flex-col justify-between rounded-xl border border-surface-line bg-surface-card p-4 transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-xs font-bold uppercase tracking-wide text-amber-700 dark:text-amber-300">3. Floor</span>
                <span class="mt-2 text-base font-bold text-surface-ink">Issue Yarn / Fabric</span>
                <span class="mt-1 text-xs text-surface-soft">Open active manufacturing orders</span>
            </a>
        @endcan

        @can('wip.view')
            <a href="{{ route('wip.board.index') }}"
               class="flex flex-col justify-between rounded-xl border border-surface-line bg-surface-card p-4 transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-xs font-bold uppercase tracking-wide text-teal-600 dark:text-teal-400">4. WIP</span>
                <span class="mt-2 text-base font-bold text-surface-ink">Record Output / Move</span>
                <span class="mt-1 text-xs text-surface-soft">Track stages &amp; record output</span>
            </a>
        @endcan

        @can('sales.create')
            <a href="{{ route('sales.dispatches.create') }}"
               class="flex flex-col justify-between rounded-xl border border-surface-line bg-surface-card p-4 transition hover:border-brand-500 hover:shadow-sm">
                <span class="text-xs font-bold uppercase tracking-wide text-rose-600 dark:text-rose-400">5. Sales</span>
                <span class="mt-2 text-base font-bold text-surface-ink">Dispatch Order</span>
                <span class="mt-1 text-xs text-surface-soft">Ship confirmed sales stock</span>
            </a>
        @endcan
    </div>

    {{-- Saved Filter Views --}}
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['open_orders' => 'Open Orders', 'low_stock' => 'Low Stock', 'qa_hold' => 'On QA Hold'] as $key => $label)
            <a href="{{ route('floor.index', ['filter' => $key]) }}"
               @class(['btn-secondary py-2 text-xs font-semibold', 'ring-2 ring-brand-500' => $filter === $key])>
                {{ $label }}
            </a>
        @endforeach
    </div>

    @if ($filter === 'open_orders')
        <x-card title="Open Manufacturing Orders" :pad="false">
            @if ($openOrders->isEmpty())
                <x-empty title="No open manufacturing orders" description="Draft or in-progress orders appear here." icon="cog" />
            @else
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr><th>MO #</th><th>Product</th><th>Planned</th><th>Status</th><th>Slip</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($openOrders as $mo)
                            <tr>
                                <td class="font-mono text-xs font-semibold">
                                    <a href="{{ route('production.orders.show', $mo) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ $mo->order_number }}</a>
                                </td>
                                <td>{{ $mo->product?->name ?? '—' }}</td>
                                <td class="font-mono text-xs">{{ rtrim(rtrim(number_format((float) $mo->planned_quantity, 6, '.', ''), '0'), '.') }} {{ $mo->stockUnit?->code }}</td>
                                <td><span class="pill pill-info">{{ ucfirst(str_replace('_', ' ', $mo->status)) }}</span></td>
                                <td><a href="{{ route('production.orders.slip', $mo) }}" target="_blank" class="btn-secondary py-1 text-xs">Print slip</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    @elseif ($filter === 'low_stock')
        <x-card title="Low Stock Addresses (Available ≤ 10)" :pad="false">
            @if ($lowStock->isEmpty())
                <x-empty title="No low stock alerts" description="All stock addresses have more than 10 units available." icon="box" />
            @else
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr><th>Product</th><th>Godown</th><th>Location</th><th>On-hand</th><th>Reserved</th><th>Available</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($lowStock as $bal)
                            <tr>
                                <td class="font-semibold">{{ $bal->product?->name ?? '—' }}</td>
                                <td class="font-mono text-xs">{{ $bal->godown?->code ?? '—' }}</td>
                                <td class="font-mono text-xs">{{ $bal->location?->code ?? '—' }}</td>
                                <td class="font-mono text-xs">{{ rtrim(rtrim(number_format((float) $bal->quantity, 6, '.', ''), '0'), '.') }}</td>
                                <td class="font-mono text-xs">{{ rtrim(rtrim(number_format((float) $bal->reserved, 6, '.', ''), '0'), '.') }}</td>
                                <td class="font-mono text-xs font-semibold text-rose-600">{{ rtrim(rtrim(number_format((float) $bal->quantity - (float) $bal->reserved, 6, '.', ''), '0'), '.') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    @else
        <x-card title="Items on QA Hold" :pad="false">
            @if ($qaHolds->isEmpty())
                <x-empty title="No items on QA hold" description="All held receipt quantities have been dispositioned." icon="shield" />
            @else
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr><th>GRN #</th><th>Line</th><th>Product</th><th>Held</th><th>Action</th></tr>
                        </thead>
                        <tbody>
                        @foreach ($qaHolds as $line)
                            <tr>
                                <td class="font-mono text-xs font-semibold">{{ $line->goodsReceipt?->grn_number ?? '—' }}</td>
                                <td class="font-mono text-xs">#{{ $line->line_no }}</td>
                                <td>{{ $line->product?->name ?? '—' }}</td>
                                <td class="font-mono text-xs">{{ rtrim(rtrim(number_format((float) $line->held_quantity, 6, '.', ''), '0'), '.') }} {{ $line->unit?->code }}</td>
                                <td><a href="{{ route('quality.holds.index') }}" class="btn-secondary py-1 text-xs">Open Hold Workbench</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    @endif
</x-app-layout>
