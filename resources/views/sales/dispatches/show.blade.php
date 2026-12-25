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
    $isDraft = $dispatch->status === 'draft';
@endphp

<x-app-layout :title="$dispatch->dispatch_number">
    <x-page-header
        :title="$dispatch->dispatch_number"
        :subtitle="'Dispatch for '.($dispatch->customer?->name ?? 'a customer').($dispatch->salesOrder ? ' · sales order '.$dispatch->salesOrder->so_number : '')"
    >
        <x-slot name="actions">
            <a href="{{ route('sales.dispatches.trace', $dispatch) }}" class="btn-secondary">Trace yarn → buyer</a>
            <a href="{{ route('sales.dispatches.index') }}" class="btn-secondary">Back to list</a>

            @if ($dispatch->salesOrder)
                <a href="{{ route('sales.orders.show', $dispatch->salesOrder) }}" class="btn-secondary">Open sales order</a>
            @endif

            @can('sales.update')
                @if ($isDraft)
                    <form method="post" action="{{ route('sales.dispatches.post', $dispatch) }}"
                          data-confirm="Post {{ $dispatch->dispatch_number }}? Stock is issued and the order progresses.">
                        @csrf
                        <button type="submit" class="btn-primary">Post dispatch</button>
                    </form>
                @endif
            @endcan

            @can('sales.delete')
                @if ($isDraft)
                    <form method="post" action="{{ route('sales.dispatches.destroy', $dispatch) }}"
                          data-confirm="Delete draft dispatch {{ $dispatch->dispatch_number }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-secondary">Delete draft</button>
                    </form>
                @endif
            @endcan
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    @php
        $dispatchNext = $isDraft
            ? 'Draft — check the items and quantities, then Post dispatch to issue the stock and progress the sales order.'
            : 'Posted — stock has been issued against this dispatch and the sales order has moved on. Print the delivery note from the header whenever you need it.';
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'posted' => 'Posted']"
        :current="$dispatch->status"
    />
    <x-next-action
        :message="$dispatchNext"
        :tone="$isDraft ? 'info' : 'success'"
    />

    <div class="mb-6 flex flex-wrap items-center gap-2 text-sm text-surface-soft">
        <span @class(['pill', 'pill-success' => ! $isDraft, 'pill-warning' => $isDraft])>{{ ucfirst($dispatch->status) }}</span>
        <span>·</span>
        <span>dated <span class="text-surface-ink">{{ $dispatch->dispatch_date?->toDateString() }}</span></span>
        @if ($dispatch->delivery_reference)
            <span>·</span>
            <span>reference <span class="text-surface-ink">{{ $dispatch->delivery_reference }}</span></span>
        @endif
        @if ($dispatch->vehicle_no)
            <span>·</span>
            <span>vehicle <span class="text-surface-ink">{{ $dispatch->vehicle_no }}</span></span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Dispatch lines" :pad="false">
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Stock qty</th>
                            <th>Address</th>
                            <th>Allocation</th>
                            <th>Package</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($dispatch->items as $item)
                            <tr>
                                <td class="text-xs text-surface-soft">{{ $item->line_no }}</td>
                                <td>
                                    <span class="font-semibold">{{ $item->product?->code }}</span>
                                    <span class="block text-xs text-surface-soft">{{ $item->product?->name }}</span>
                                    @if ($item->variant)
                                        <span class="pill pill-neutral">{{ $item->variant->sku }}</span>
                                    @endif
                                    @if ($item->note)
                                        <span class="block pt-1 text-xs text-surface-soft">{{ $item->note }}</span>
                                    @endif
                                </td>
                                <td class="font-mono text-xs">{{ $fmt($item->dispatched_quantity) }} {{ $item->unit?->code }}</td>
                                <td class="font-mono text-xs">{{ $fmt($item->stock_quantity) }} {{ $item->stockUnit?->code }}</td>
                                <td class="text-xs">
                                    {{ $item->godown?->code }}
                                    <span class="text-surface-soft">{{ $item->location?->code ? '· '.$item->location->code : '· whole godown' }}</span>
                                </td>
                                <td class="text-xs">
                                    @if ($item->salesAllocation)
                                        #{{ $item->sales_allocation_id }}
                                        <span class="block text-surface-soft">{{ ucfirst(str_replace('_', ' ', $item->salesAllocation->status)) }}</span>
                                    @else
                                        <span class="text-surface-soft">Unallocated</span>
                                    @endif
                                </td>
                                <td class="text-xs">
                                    {{ $item->inventoryPackage?->package_code ?? '—' }}
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Dispatch details">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Customer</dt>
                        <dd class="mt-1">{{ $dispatch->customer?->name }} <span class="font-mono text-xs text-surface-soft">{{ $dispatch->customer?->code }}</span></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Sales order</dt>
                        <dd class="mt-1">
                            @if ($dispatch->salesOrder)
                                <a href="{{ route('sales.orders.show', $dispatch->salesOrder) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                    {{ $dispatch->salesOrder->so_number }}
                                </a>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    @if ($dispatch->branch)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Branch</dt>
                            <dd class="mt-1 text-surface-soft">{{ $dispatch->branch->code }} — {{ $dispatch->branch->name }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Staged by</dt>
                        <dd class="mt-1 text-surface-soft">{{ $dispatch->dispatcher?->name ?? '—' }}</dd>
                    </div>
                    @if ($dispatch->posted_at)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Posted</dt>
                            <dd class="mt-1 text-surface-soft">
                                {{ $dispatch->poster?->name }}
                                <span class="block text-xs">{{ $dispatch->posted_at->format('d M Y H:i') }}</span>
                            </dd>
                        </div>
                    @endif
                    @if ($dispatch->notes)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Notes</dt>
                            <dd class="mt-1 text-surface-soft">{{ $dispatch->notes }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($isDraft)
                    <p class="mt-4 border-t border-surface-line pt-4 text-xs text-surface-soft">
                        Draft dispatches do not move stock. Posting consumes any chosen allocation, issues the stock and refreshes the sales order's progress.
                    </p>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
