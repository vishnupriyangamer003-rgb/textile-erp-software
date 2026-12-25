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

    $requirementStatusTone = [
        'pending' => 'pill-warning',
        'linked_to_production' => 'pill-info',
        'fulfilled' => 'pill-success',
        'cancelled' => 'pill-neutral',
    ];
@endphp

<x-app-layout :title="'Production requirements — '.$so->so_number">
    <x-page-header
        :title="'Production requirements — '.$so->so_number"
        subtitle="Record what stock cannot cover. Each requirement is a snapshot Phase 9 manufacturing can bind to a production order."
    >
        <x-slot name="actions">
            <a href="{{ route('sales.orders.show', $so) }}" class="btn-secondary">Back to order</a>
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    @if ($errors->any())
        <ul class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="space-y-6">
        @foreach ($so->items as $item)
            @php
                $maxRequestable = max(0.0, round($item->unallocatedRemainingToDispatch() - $item->pendingProductionQuantity(), 6));
            @endphp

            <x-card
                :title="'Line '.$item->line_no.' · '.($item->product?->code ?? 'Product')"
                :subtitle="($item->product?->name ?? '').($item->variant ? ' · '.$item->variant->sku : '')"
            >
                <div class="mb-4 flex flex-wrap gap-4 text-xs text-surface-soft">
                    <span>remaining to dispatch <span class="font-mono text-surface-ink">{{ $fmt($item->remainingToDispatch()) }} {{ $item->stockUnit?->code }}</span></span>
                    <span>unallocated <span class="font-mono text-surface-ink">{{ $fmt($item->unallocatedRemainingToDispatch()) }}</span></span>
                    <span>already requested <span class="font-mono text-surface-ink">{{ $fmt($item->pendingProductionQuantity()) }}</span></span>
                    <span>max requestable <span class="font-mono font-semibold text-surface-ink">{{ $fmt($maxRequestable) }}</span></span>
                </div>

                @if ($item->productionRequirements->isEmpty())
                    <p class="mb-4 text-sm text-surface-soft">No production requests on this line yet.</p>
                @else
                    <div class="mb-5 overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Requested</th>
                                <th>Required</th>
                                <th>Available snapshot</th>
                                <th>Shortfall</th>
                                <th>Fulfilled</th>
                                <th>Status</th>
                                <th class="text-right">Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($item->productionRequirements as $requirement)
                                <tr>
                                    <td class="whitespace-nowrap text-xs text-surface-soft">
                                        {{ $requirement->requested_at?->format('d M Y H:i') ?? '—' }}
                                        <span class="block">{{ $requirement->requester?->name }}</span>
                                    </td>
                                    <td class="font-mono text-xs">{{ $fmt($requirement->required_stock_quantity) }} {{ $requirement->stockUnit?->code }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($requirement->available_stock_snapshot) }}</td>
                                    <td class="font-mono text-xs font-semibold">{{ $fmt($requirement->shortfall_quantity) }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($requirement->fulfilled_quantity) }}</td>
                                    <td>
                                        <span class="pill {{ $requirementStatusTone[$requirement->status] ?? 'pill-neutral' }}">
                                            {{ ucfirst(str_replace('_', ' ', $requirement->status)) }}
                                        </span>
                                        @if ($requirement->notes)
                                            <span class="block pt-1 text-xs text-surface-soft">{{ $requirement->notes }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right">
                                        @can('sales.update')
                                            @if ($requirement->status === 'pending' && $requirement->production_order_id === null)
                                                <form method="post" action="{{ route('sales.requirements.cancel', $requirement) }}"
                                                      data-confirm="Cancel this production requirement?">
                                                    @csrf
                                                    <button type="submit" class="btn-ghost py-1 text-xs">Cancel</button>
                                                </form>
                                            @else
                                                <span class="text-xs text-surface-soft">—</span>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @can('sales.update')
                    @if ($maxRequestable > 0 && in_array($so->status, ['confirmed', 'partially_dispatched'], true))
                        <form method="post" action="{{ route('sales.requirements.store', [$so, $item]) }}"
                              class="rounded-xl border border-dashed border-surface-line p-4">
                            @csrf
                            <p class="mb-3 text-xs font-bold uppercase tracking-wider text-surface-soft">Record a production requirement</p>

                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <div>
                                    <label class="field-label" for="shortfall-{{ $item->id }}">Shortfall quantity *</label>
                                    <input id="shortfall-{{ $item->id }}" name="shortfall_quantity" type="number" step="any"
                                           min="0.000001" max="{{ $maxRequestable }}" value="{{ $fmt($maxRequestable) }}"
                                           class="field">
                                    <p class="mt-1 text-xs text-surface-soft">Leave blank to suggest the uncovered quantity.</p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="field-label" for="notes-{{ $item->id }}">Notes</label>
                                    <input id="notes-{{ $item->id }}" name="notes" type="text" maxlength="500"
                                           placeholder="Why production is needed" class="field">
                                </div>

                                <div class="flex items-end">
                                    <button type="submit" class="btn-primary w-full">Request production</button>
                                </div>
                            </div>
                        </form>
                    @elseif (! in_array($so->status, ['confirmed', 'partially_dispatched'], true))
                        <p class="text-sm text-surface-soft">Confirm the sales order before requesting production.</p>
                    @else
                        <p class="text-sm text-surface-soft">Every uncovered unit on this line is already requested.</p>
                    @endif
                @endcan
            </x-card>
        @endforeach
    </div>
</x-app-layout>
