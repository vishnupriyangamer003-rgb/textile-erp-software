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
<x-app-layout title="Purchase orders">
    <x-page-header
        title="Purchase orders"
        subtitle="Quantity-only procurement orders across raw materials, stage goods, finished goods, packaging and spares."
    >
        <x-slot name="actions">
            @can('purchase.create')
                <a href="{{ route('purchase.orders.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New purchase order
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search PO number, supplier or reference…"
                       class="field max-w-xs py-1.5" aria-label="Search purchase orders">
                <select name="status" class="field max-w-xs py-1.5" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $status !== '')
                    <a href="{{ route('purchase.orders.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($orders->isEmpty())
            <x-empty
                title="No purchase orders yet"
                description="Create a purchase order to plan incoming yarn, fabric, dyes or packaging against a supplier."
                icon="cart"
            >
                <x-slot name="action">
                    @can('purchase.create')
                        <a href="{{ route('purchase.orders.create') }}" class="btn-primary">New purchase order</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Order # (PO)</th>
                        <th>Supplier</th>
                        <th>Order date</th>
                        <th>Expected</th>
                        <th>Lines</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        @php
                            $tone = match ($order->status) {
                                'approved', 'received' => 'pill-success',
                                'submitted' => 'pill-info',
                                'partially_received' => 'pill-warning',
                                'cancelled' => 'pill-danger',
                                default => 'pill-neutral',
                            };
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('purchase.orders.show', $order) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $order->po_number }}
                                </a>
                                @if ($order->reference)
                                    <div class="text-xs text-surface-soft">{{ $order->reference }}</div>
                                @endif
                            </td>
                            <td class="font-semibold">
                                {{ $order->supplier?->name }}
                                <span class="ml-1 font-mono text-xs font-normal text-surface-soft">{{ $order->supplier?->code }}</span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $order->order_date?->format('d M Y') }}</td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $order->expected_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $order->items_count }}</td>
                            <td>
                                <span class="{{ $tone }}">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('purchase.orders.show', $order) }}"
                                       title="View {{ $order->po_number }}"
                                       aria-label="View {{ $order->po_number }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @if ($order->status === 'draft')
                                        @can('purchase.update')
                                            <a href="{{ route('purchase.orders.edit', $order) }}"
                                               title="Edit {{ $order->po_number }}"
                                               aria-label="Edit {{ $order->po_number }}"
                                               class="btn-icon">
                                                <x-icon name="pencil" :size="16" />
                                            </a>
                                        @endcan
                                        @can('purchase.delete')
                                            <form method="post" action="{{ route('purchase.orders.destroy', $order) }}"
                                                  data-confirm="Delete draft PO {{ $order->po_number }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Delete {{ $order->po_number }}"
                                                        aria-label="Delete {{ $order->po_number }}"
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
                {{ $orders->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
