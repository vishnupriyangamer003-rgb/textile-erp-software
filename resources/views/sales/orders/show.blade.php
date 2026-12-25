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
        'confirmed' => 'pill-info',
        'partially_dispatched' => 'pill-warning',
        'dispatched' => 'pill-success',
        'closed' => 'pill-success',
        'cancelled' => 'pill-danger',
    ][$so->status] ?? 'pill-neutral';

    $allocStatusTone = [
        'active' => 'pill-info',
        'partially_dispatched' => 'pill-warning',
        'dispatched' => 'pill-success',
        'released' => 'pill-neutral',
    ];

    $requirementStatusTone = [
        'pending' => 'pill-warning',
        'linked_to_production' => 'pill-info',
        'fulfilled' => 'pill-success',
        'cancelled' => 'pill-neutral',
    ];

    $isDraft = $so->status === 'draft';
    $canDispatch = crudEnabled() && in_array($so->status, ['confirmed', 'partially_dispatched'], true);
@endphp

<x-app-layout :title="$so->so_number">
    <x-page-header
        :title="$so->so_number.' — '.($so->customer?->name ?? 'Customer')"
        subtitle="Quantity-only sales order: allocate stock, record production shortfalls, dispatch what is available."
    >
        <x-slot name="actions">
            <a href="{{ route('sales.orders.index') }}" class="btn-secondary">Back to list</a>

            @can('sales.update')
                @if ($isDraft)
                    <a href="{{ route('sales.orders.edit', $so) }}" class="btn-secondary">
                        <x-icon name="pencil" :size="16" /> Edit draft
                    </a>
                @endif
            @endcan

            @can('sales.approve')
                @if ($isDraft)
                    <form method="post" action="{{ route('sales.orders.confirm', $so) }}"
                          data-confirm="Confirm {{ $so->so_number }}? Lines become allocatable.">
                        @csrf
                        <button type="submit" class="btn-primary">Confirm order</button>
                    </form>
                @endif
            @endcan

            @can('sales.create')
                @if ($canDispatch)
                    <a href="{{ route('sales.dispatches.create', ['sales_order_id' => $so->id]) }}" class="btn-primary">
                        <x-icon name="plus" :size="16" /> New dispatch
                    </a>
                @endif
            @endcan
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    @php
        $soNext = match ($so->status) {
            'draft' => 'Review ordered quantities and click Confirm order so stock can be reserved for this customer.',
            'confirmed', 'partially_dispatched' => 'Allocate available stock (on-hand − reserved), record production shortfalls if short, and create a Dispatch when ready to ship.',
            'dispatched', 'closed' => 'All ordered stock has been dispatched or closed.',
            default => 'Sales order cancelled.',
        };
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'confirmed' => 'Confirmed', 'partially_dispatched' => 'Dispatching', 'dispatched' => 'Dispatched']"
        :current="$so->status"
    />
    <x-next-action
        :message="$soNext"
        :action-label="$canDispatch ? 'New dispatch' : null"
        :action-url="$canDispatch ? route('sales.dispatches.create', ['sales_order_id' => $so->id]) : null"
        :tone="$canDispatch ? 'success' : 'info'"
    />

    <div class="mb-6 flex flex-wrap items-center gap-2 text-sm text-surface-soft">
        <span class="pill {{ $statusTone }}">{{ ucfirst(str_replace('_', ' ', $so->status)) }}</span>
        <span>·</span>
        <span>customer <span class="text-surface-ink">{{ $so->customer?->code }}</span></span>
        @if ($so->branch)
            <span>·</span>
            <span>branch <span class="text-surface-ink">{{ $so->branch->code }}</span></span>
        @endif
        <span>·</span>
        <span>ordered {{ $so->order_date?->toDateString() }}</span>
        @if ($so->requested_delivery_date)
            <span>·</span>
            <span>requested by {{ $so->requested_delivery_date->toDateString() }}</span>
        @endif
        @if ($so->customer_po_no)
            <span>·</span>
            <span>customer PO <span class="text-surface-ink">{{ $so->customer_po_no }}</span></span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Order lines" :pad="false">
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>Product</th>
                            <th>Ordered</th>
                            <th>Stock qty</th>
                            <th>Dispatched</th>
                            <th>Remaining</th>
                            <th>Status</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($so->items as $item)
                            <tr>
                                <td class="text-xs text-surface-soft">{{ $item->line_no }}</td>
                                <td>
                                    <span class="font-semibold">{{ $item->product?->code }}</span>
                                    <span class="block text-xs text-surface-soft">{{ $item->product?->name }}</span>
                                    @if ($item->variant)
                                        <span class="pill pill-neutral">{{ $item->variant->sku }}</span>
                                    @endif
                                </td>
                                <td class="font-mono text-xs">{{ $fmt($item->ordered_quantity) }} {{ $item->unit?->code }}</td>
                                <td class="font-mono text-xs">{{ $fmt($item->stock_quantity) }} {{ $item->stockUnit?->code }}</td>
                                <td class="font-mono text-xs">{{ $fmt($item->dispatched_stock_quantity) }}</td>
                                <td class="font-mono text-xs font-semibold">{{ $fmt($item->remainingToDispatch()) }}</td>
                                <td>
                                    <span @class([
                                        'pill',
                                        'pill-success' => $item->status === 'dispatched',
                                        'pill-warning' => $item->status === 'partially_dispatched',
                                        'pill-danger' => $item->status === 'cancelled',
                                        'pill-neutral' => in_array($item->status, ['open', 'closed'], true),
                                    ])>{{ ucfirst(str_replace('_', ' ', $item->status)) }}</span>
                                    @if ($item->instructions)
                                        <span class="block pt-1 text-xs text-surface-soft">{{ $item->instructions }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>

            <x-card title="Stock availability" subtitle="Live on-hand − reserved for each line, in the product's stock unit. Nothing is reserved by this preview.">
                <div class="space-y-4">
                    @foreach ($so->items as $item)
                        @php($stock = $availability[$item->id])
                        <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <p class="text-sm font-semibold">
                                    Line {{ $item->line_no }} · {{ $item->product?->code }}
                                    <span class="font-normal text-surface-soft">{{ $item->product?->name }}@if ($item->variant) · {{ $item->variant->sku }}@endif</span>
                                </p>
                                <p class="text-xs text-surface-soft">
                                    on hand <span class="font-mono">{{ $fmt($stock['on_hand']) }}</span>
                                    · reserved <span class="font-mono">{{ $fmt($stock['reserved']) }}</span>
                                    · <span class="font-semibold text-brand-700 dark:text-brand-300">available <span class="font-mono">{{ $fmt($stock['available']) }}</span></span>
                                </p>
                            </div>

                            @if ($stock['addresses'] === [])
                                <p class="mt-2 text-xs text-surface-soft">No stock on record for this product yet.</p>
                            @else
                                <div class="mt-3 overflow-x-auto">
                                    <table class="erp-table text-xs">
                                        <thead>
                                        <tr>
                                            <th>Godown</th>
                                            <th>Location</th>
                                            <th>On hand</th>
                                            <th>Reserved</th>
                                            <th>Available</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @foreach ($stock['addresses'] as $address)
                                            <tr>
                                                <td>{{ $address['godown_code'] }} — {{ $address['godown_name'] }}</td>
                                                <td class="text-surface-soft">{{ $address['location_code'] ? $address['location_code'].' — '.$address['location_name'] : 'Whole godown' }}</td>
                                                <td class="font-mono">{{ $fmt($address['on_hand']) }}</td>
                                                <td class="font-mono">{{ $fmt($address['reserved']) }}</td>
                                                <td class="font-mono font-semibold">{{ $fmt($address['available']) }}</td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-card>

            <x-card title="Stock allocations" :pad="false">
                <p class="mb-3 text-sm text-surface-soft">
                    An <x-help-tip term="Allocation" /> promises specific godown stock to one line so no other order can take it.
                </p>

                <x-slot name="actions">
                    @can('sales.update')
                        @if ($canDispatch)
                            <a href="{{ route('sales.allocations.index', $so) }}" class="btn-secondary">Allocate stock</a>
                        @endif
                    @endcan
                </x-slot>

                @if ($so->allocations->isEmpty())
                    <x-empty title="No allocations" description="Allocate stock per line to promise specific godowns and locations." icon="box" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Line</th>
                                <th>Address</th>
                                <th>Allocated</th>
                                <th>Dispatched</th>
                                <th>Released</th>
                                <th>Remaining</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($so->allocations->sortBy('sales_order_item_id') as $allocation)
                                <tr>
                                    <td class="text-xs">{{ $allocation->salesOrderItem?->line_no }}</td>
                                    <td class="text-xs">
                                        {{ $allocation->godown?->code }}
                                        <span class="text-surface-soft">{{ $allocation->location?->code ? '· '.$allocation->location->code : '· whole godown' }}</span>
                                    </td>
                                    <td class="font-mono text-xs">{{ $fmt($allocation->allocated_stock_quantity) }} {{ $allocation->stockUnit?->code }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($allocation->dispatched_stock_quantity) }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($allocation->released_stock_quantity) }}</td>
                                    <td class="font-mono text-xs font-semibold">{{ $fmt($allocation->remainingQuantity()) }}</td>
                                    <td>
                                        <span @class([
                                            'pill',
                                            'pill-success' => $allocation->status === 'dispatched',
                                            'pill-warning' => $allocation->status === 'partially_dispatched',
                                            'pill-info' => $allocation->status === 'active',
                                            'pill-neutral' => $allocation->status === 'released',
                                        ])>{{ ucfirst(str_replace('_', ' ', $allocation->status)) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            <x-card title="Production requirements" :pad="false">
                <x-slot name="actions">
                    @can('sales.update')
                        @if ($canDispatch)
                            <a href="{{ route('sales.requirements.index', $so) }}" class="btn-secondary">Request production</a>
                        @endif
                    @endcan
                </x-slot>

                @if ($so->productionRequirements->isEmpty())
                    <x-empty title="No production requests" description="Record a shortfall when stock cannot cover an open line — Phase 9 binds the manufacturing order." icon="cog" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Line</th>
                                <th>Required</th>
                                <th>Available snapshot</th>
                                <th>Shortfall</th>
                                <th>Fulfilled</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($so->productionRequirements as $requirement)
                                <tr>
                                    <td class="text-xs">{{ $requirement->salesOrderItem?->line_no }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($requirement->required_stock_quantity) }} {{ $requirement->stockUnit?->code }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($requirement->available_stock_snapshot) }}</td>
                                    <td class="font-mono text-xs font-semibold">{{ $fmt($requirement->shortfall_quantity) }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($requirement->fulfilled_quantity) }}</td>
                                    <td>
                                        <span class="pill {{ $requirementStatusTone[$requirement->status] ?? 'pill-neutral' }}">
                                            {{ ucfirst(str_replace('_', ' ', $requirement->status)) }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            <x-card title="Dispatches" :pad="false">
                @if ($so->dispatches->isEmpty())
                    <x-empty title="No dispatches" description="Stage a dispatch to issue stock against this order." icon="receipt" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Dispatch</th>
                                <th>Date</th>
                                <th>Lines</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($so->dispatches as $dispatch)
                                <tr>
                                    <td>
                                        <a href="{{ route('sales.dispatches.show', $dispatch) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                            {{ $dispatch->dispatch_number }}
                                        </a>
                                    </td>
                                    <td class="whitespace-nowrap text-xs text-surface-soft">{{ $dispatch->dispatch_date?->format('d M Y') }}</td>
                                    <td>{{ $dispatch->items->count() }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-success' => $dispatch->status === 'posted', 'pill-warning' => $dispatch->status === 'draft'])>
                                            {{ ucfirst($dispatch->status) }}
                                        </span>
                                    </td>
                                    <td class="text-right">
                                        <a href="{{ route('sales.dispatches.show', $dispatch) }}" class="btn-icon"
                                           title="View {{ $dispatch->dispatch_number }}" aria-label="View {{ $dispatch->dispatch_number }}">
                                            <x-icon name="eye" :size="16" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Order details">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Customer</dt>
                        <dd class="mt-1">{{ $so->customer?->name }} <span class="font-mono text-xs text-surface-soft">{{ $so->customer?->code }}</span></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Order date</dt>
                        <dd class="mt-1">{{ $so->order_date?->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Requested delivery</dt>
                        <dd class="mt-1">{{ $so->requested_delivery_date?->format('d M Y') ?? 'Not set' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Created</dt>
                        <dd class="mt-1 text-surface-soft">
                            {{ $so->creator?->name ?? '—' }}
                            @if ($so->created_at)
                                <span class="block text-xs">{{ $so->created_at->format('d M Y H:i') }}</span>
                            @endif
                        </dd>
                    </div>
                    @if ($so->confirmed_at)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Confirmed</dt>
                            <dd class="mt-1 text-surface-soft">{{ $so->confirmer?->name }} <span class="block text-xs">{{ $so->confirmed_at->format('d M Y H:i') }}</span></dd>
                        </div>
                    @endif
                    @if ($so->closed_at)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Closed</dt>
                            <dd class="mt-1 text-surface-soft">{{ $so->closer?->name }} <span class="block text-xs">{{ $so->closed_at->format('d M Y H:i') }}</span></dd>
                        </div>
                    @endif
                    @if ($so->cancelled_at)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Cancelled</dt>
                            <dd class="mt-1 text-surface-soft">{{ $so->canceller?->name }} <span class="block text-xs">{{ $so->cancelled_at->format('d M Y H:i') }}</span></dd>
                        </div>
                    @endif
                </dl>

                @if ($so->notes)
                    <div class="mt-4 border-t border-surface-line pt-4">
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Notes</dt>
                        <p class="mt-1 text-sm text-surface-soft">{{ $so->notes }}</p>
                    </div>
                @endif
            </x-card>

            <x-card title="Lifecycle">
                <div class="space-y-2">
                    @can('sales.update')
                        @if ($canDispatch)
                            <form method="post" action="{{ route('sales.orders.close', $so) }}"
                                  data-confirm="Short-close {{ $so->so_number }}? Release allocations first.">
                                @csrf
                                <button type="submit" class="btn-secondary w-full">Short-close order</button>
                            </form>
                        @endif

                        @if (in_array($so->status, ['draft', 'confirmed'], true))
                            <form method="post" action="{{ route('sales.orders.cancel', $so) }}"
                                  data-confirm="Cancel {{ $so->so_number }}?">
                                @csrf
                                <button type="submit" class="btn-secondary w-full">Cancel order</button>
                            </form>
                        @endif
                    @endcan

                    @can('sales.delete')
                        @if ($isDraft)
                            <form method="post" action="{{ route('sales.orders.destroy', $so) }}"
                                  data-confirm="Delete draft {{ $so->so_number }}? The number stays reserved.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-icon-danger w-full justify-center py-2">Delete draft</button>
                            </form>
                        @endif
                    @endcan

                    @if (! $isDraft && ! in_array($so->status, ['confirmed', 'partially_dispatched'], true))
                        <p class="text-sm text-surface-soft">This order is {{ str_replace('_', ' ', $so->status) }} — no further lifecycle actions.</p>
                    @endif
                </div>
            </x-card>
        </div>
    </div>
</x-app-layout>
