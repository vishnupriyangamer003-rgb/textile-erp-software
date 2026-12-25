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
<x-app-layout title="Dispatches">
    <x-page-header
        title="Dispatches"
        subtitle="Draft a delivery against a confirmed sales order; posting issues stock and updates order progress."
    >
        <x-slot name="actions">
            @can('sales.create')
                <a href="{{ route('sales.dispatches.create') }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New dispatch
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search dispatch number, SO, customer or vehicle…"
                       class="field max-w-xs py-1.5" aria-label="Search dispatches">
                <select name="status" class="field max-w-xs py-1.5" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected($status === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $status !== '')
                    <a href="{{ route('sales.dispatches.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($dispatches->isEmpty())
            <x-empty
                title="No dispatches yet"
                description="Stage a dispatch from a confirmed sales order to issue stock to the customer."
                icon="receipt"
            >
                <x-slot name="action">
                    @can('sales.create')
                        <a href="{{ route('sales.dispatches.create') }}" class="btn-primary">New dispatch</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Dispatch</th>
                        <th>Sales order</th>
                        <th>Customer</th>
                        <th>Date</th>
                        <th>Lines</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($dispatches as $dispatch)
                        <tr>
                            <td>
                                <a href="{{ route('sales.dispatches.show', $dispatch) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $dispatch->dispatch_number }}
                                </a>
                                @if ($dispatch->delivery_reference)
                                    <div class="text-xs text-surface-soft">{{ $dispatch->delivery_reference }}</div>
                                @endif
                            </td>
                            <td class="font-mono text-xs">
                                @if ($dispatch->salesOrder)
                                    <a href="{{ route('sales.orders.show', $dispatch->salesOrder) }}" class="hover:underline">
                                        {{ $dispatch->salesOrder->so_number }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="font-semibold">{{ $dispatch->customer?->name }}</td>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $dispatch->dispatch_date?->format('d M Y') }}</td>
                            <td>{{ $dispatch->items_count }}</td>
                            <td>
                                <span @class(['pill', 'pill-success' => $dispatch->status === 'posted', 'pill-warning' => $dispatch->status === 'draft'])>
                                    {{ ucfirst($dispatch->status) }}
                                </span>
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <a href="{{ route('sales.dispatches.show', $dispatch) }}" class="btn-icon"
                                       title="View {{ $dispatch->dispatch_number }}" aria-label="View {{ $dispatch->dispatch_number }}">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                    @if ($dispatch->status === 'draft')
                                        @can('sales.delete')
                                            <form method="post" action="{{ route('sales.dispatches.destroy', $dispatch) }}"
                                                  data-confirm="Delete draft dispatch {{ $dispatch->dispatch_number }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-icon-danger"
                                                        title="Delete {{ $dispatch->dispatch_number }}"
                                                        aria-label="Delete {{ $dispatch->dispatch_number }}">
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
                {{ $dispatches->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
