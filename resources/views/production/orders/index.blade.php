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
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');

    $statusTone = [
        'draft' => 'pill-warning',
        'in_progress' => 'pill-info',
        'completed' => 'pill-success',
        'cancelled' => 'pill-danger',
    ];
@endphp

<x-app-layout title="Manufacturing orders">
    <x-page-header
        title="Manufacturing orders"
        subtitle="Order-based and stock-based production: BOM explosion, floor issues/returns/consumption, stage completion, and excess-output allocation."
    >
        <x-slot name="actions">
            @can('production.create')
                <a href="{{ route('production.orders.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New production order
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('production._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}"
                       placeholder="Search MO number or product…"
                       class="field w-full py-1.5 sm:w-64" aria-label="Search manufacturing orders">

                <select name="status" class="field w-full py-1.5 sm:w-44" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $candidate)
                        <option value="{{ $candidate }}" @selected($status === $candidate)>
                            {{ ucfirst(str_replace('_', ' ', $candidate)) }}
                        </option>
                    @endforeach
                </select>

                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $status !== '')
                    <a href="{{ route('production.orders.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($orders->isEmpty())
            <x-empty
                title="No manufacturing orders yet"
                description="Create a production order (order-based or stock-based) to explode the approved BOM, snapshot stages, issue material, and receive finished output."
                icon="cog"
            >
                <x-slot name="action">
                    @can('production.create')
                        <a href="{{ route('production.orders.create') }}" class="btn-primary">New production order</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>MO #</th>
                        <th>Product</th>
                        <th>Method</th>
                        <th>Department</th>
                        <th class="text-right">Planned</th>
                        <th class="text-right">Good output</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="font-mono text-xs font-semibold">
                                <a href="{{ route('production.orders.show', $order) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $order->order_number }}
                                </a>
                            </td>
                            <td>
                                <span class="font-semibold text-surface-ink">{{ $order->product?->name ?? '—' }}</span>
                                @if ($order->product?->code)
                                    <span class="block font-mono text-xs text-surface-soft">{{ $order->product->code }}</span>
                                @endif
                            </td>
                            <td>
                                <span class="pill pill-neutral">{{ str_replace('_', ' ', $order->method) }}</span>
                            </td>
                            <td class="text-surface-soft">{{ $order->department?->name ?? '—' }}</td>
                            <td class="num">
                                {{ $fmt($order->planned_quantity) }}
                                <span class="text-xs text-surface-soft">{{ $order->stockUnit?->code }}</span>
                            </td>
                            <td class="num">
                                {{ $fmt($order->received_good_quantity) }}
                                <span class="text-xs text-surface-soft">{{ $order->stockUnit?->code }}</span>
                            </td>
                            <td>
                                <span class="pill {{ $statusTone[$order->status] ?? 'pill-neutral' }}">
                                    {{ ucfirst(str_replace('_', ' ', $order->status)) }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('production.orders.show', $order) }}"
                                       title="Open {{ $order->order_number }}"
                                       aria-label="Open {{ $order->order_number }}"
                                       class="btn-icon">
                                        <x-icon name="eye" :size="16" />
                                    </a>

                                    @can('production.delete')
                                        @if ($order->isDraft())
                                            <form method="post" action="{{ route('production.orders.destroy', $order) }}"
                                                  data-confirm="Delete draft {{ $order->order_number }}? Linked requirements will revert to pending.">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Delete {{ $order->order_number }}"
                                                        aria-label="Delete {{ $order->order_number }}"
                                                        class="btn-icon-danger">
                                                    <x-icon name="trash" :size="16" />
                                                </button>
                                            </form>
                                        @endif
                                    @endcan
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
