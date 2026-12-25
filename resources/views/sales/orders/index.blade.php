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
<x-app-layout title="Sales orders">
    <x-page-header
        title="Sales orders"
        subtitle="Quantity-only customer orders: reserve stock, record production shortfalls, then dispatch."
    >
        <x-slot name="actions">
            @can('sales.create')
                <a href="{{ route('sales.orders.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New sales order
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search SO number, customer or PO reference…"
                       class="field max-w-xs py-1.5" aria-label="Search sales orders">
                <select name="status" class="field max-w-xs py-1.5" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst(str_replace('_', ' ', $st)) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $status !== '')
                    <a href="{{ route('sales.orders.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($orders->isEmpty())
            <x-empty
                title="No sales orders yet"
                description="Create a sales order to promise fabric or garments to a customer against on-hand stock."
                icon="receipt"
            >
                <x-slot name="action">
                    @can('sales.create')
                        <a href="{{ route('sales.orders.create') }}" class="btn-primary">New sales order</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>SO number</th>
                        <th>Customer</th>
                        <th>Order date</th>
                        <th>Requested by</th>
                        <th>Lines</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        @php
                            $tone = match ($order->status) {
                                'dispatched', 'closed' => 'pill-success',
                                'confirmed' => 'pill-info',
                                'partially_dispatched' => 'pill-warning',
                                'cancelled' => 'pill-danger',
                                default => 'pill-neutral',
                            };
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('sales.orders.show', $order) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $order->so_number }}
                                </a>
                                @if ($order->customer_po_no)
                                    <div class="text-xs text-surface-soft">PO {{ $order->customer_po_no }}</div>
                                @endif
                            </td>
                            <td class="font-semibold">
                                {{ $order->customer?->name }}
                                <span class="ml-1 font-mono text-xs font-normal text-surface-soft">{{ $order->customer?->code }}</span>
                            </td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $order->order_date?->format('d M Y') }}</td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $order->requested_delivery_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $order->items_count }}</td>
                            <td>
                                <span class="pill {{ $tone }}">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('sales.orders.show', $order) }}"
                                       title="View {{ $order->so_number }}"
                                       aria-label="View {{ $order->so_number }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @if ($order->status === 'draft')
                                        @can('sales.update')
                                            <a href="{{ route('sales.orders.edit', $order) }}"
                                               title="Edit {{ $order->so_number }}"
                                               aria-label="Edit {{ $order->so_number }}"
                                               class="btn-icon">
                                                <x-icon name="pencil" :size="16" />
                                            </a>
                                        @endcan
                                        @can('sales.delete')
                                            <form method="post" action="{{ route('sales.orders.destroy', $order) }}"
                                                  data-confirm="Delete draft sales order {{ $order->so_number }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Delete {{ $order->so_number }}"
                                                        aria-label="Delete {{ $order->so_number }}"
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
