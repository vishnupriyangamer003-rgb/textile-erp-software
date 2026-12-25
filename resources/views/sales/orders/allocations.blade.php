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

    $locationsJson = $godowns->flatMap(fn ($godown) => $godown->locations->map(fn ($location) => [
        'id' => (string) $location->id,
        'godown_id' => (string) $godown->id,
        'label' => $godown->code.' · '.$location->code.' — '.$location->name,
    ]))->values();
@endphp

<x-app-layout :title="'Allocations — '.$so->so_number">
    <x-page-header
        :title="'Allocations — '.$so->so_number"
        subtitle="Reserve stock at a specific godown and location for each confirmed line. Reserving shrinks available stock, not on-hand."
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
            <x-card
                :title="'Line '.$item->line_no.' · '.($item->product?->code ?? 'Product')"
                :subtitle="($item->product?->name ?? '').($item->variant ? ' · '.$item->variant->sku : '')"
            >
                <div class="mb-4 flex flex-wrap gap-4 text-xs text-surface-soft">
                    <span>ordered <span class="font-mono text-surface-ink">{{ $fmt($item->stock_quantity) }} {{ $item->stockUnit?->code }}</span></span>
                    <span>dispatched <span class="font-mono text-surface-ink">{{ $fmt($item->dispatched_stock_quantity) }}</span></span>
                    <span>allocated <span class="font-mono text-surface-ink">{{ $fmt($item->activeAllocatedStockQuantity()) }}</span></span>
                    <span>remaining to allocate <span class="font-mono font-semibold text-surface-ink">{{ $fmt($item->remainingToAllocate()) }}</span></span>
                </div>

                @if ($item->allocations->isEmpty())
                    <p class="mb-4 text-sm text-surface-soft">No reservations on this line yet.</p>
                @else
                    <div class="mb-5 overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Address</th>
                                <th>Allocated</th>
                                <th>Dispatched</th>
                                <th>Released</th>
                                <th>Remaining</th>
                                <th>Status</th>
                                <th class="text-right">Release</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($item->allocations as $allocation)
                                <tr>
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
                                    <td>
                                        @if (in_array($allocation->status, ['active', 'partially_dispatched'], true) && $allocation->remainingQuantity() > 0)
                                            @can('sales.update')
                                                <form method="post" action="{{ route('sales.allocations.release', $allocation) }}"
                                                      class="flex items-center justify-end gap-2">
                                                    @csrf
                                                    <input type="number" name="quantity" step="any" min="0.000001"
                                                           value="{{ $fmt($allocation->remainingQuantity()) }}"
                                                           class="field w-24 py-1 text-xs" aria-label="Release quantity">
                                                    <button type="submit" class="btn-secondary py-1 text-xs">Release</button>
                                                </form>
                                            @endcan
                                        @else
                                            <span class="text-xs text-surface-soft">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @can('sales.update')
                    @if ($item->remainingToAllocate() > 0 && in_array($so->status, ['confirmed', 'partially_dispatched'], true))
                        <form method="post"
                              action="{{ route('sales.allocations.store', [$so, $item]) }}"
                              class="rounded-xl border border-dashed border-surface-line p-4"
                              x-data="{
                                  godown: '',
                                  locations: @js($locationsJson),
                                  locationsFor(godownId) {
                                      return godownId ? this.locations.filter(l => l.godown_id === String(godownId)) : [];
                                  }
                              }">
                            @csrf
                            <p class="mb-3 text-xs font-bold uppercase tracking-wider text-surface-soft">Reserve more stock</p>

                            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                <div>
                                    <label class="field-label" for="godown-{{ $item->id }}">Godown *</label>
                                    <select id="godown-{{ $item->id }}" name="godown_id" x-model="godown" required class="field">
                                        <option value="">Select godown…</option>
                                        @foreach ($godowns as $godown)
                                            <option value="{{ $godown->id }}">{{ $godown->code }} — {{ $godown->name }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label class="field-label" for="location-{{ $item->id }}">Location</label>
                                    <select id="location-{{ $item->id }}" name="location_id" class="field">
                                        <option value="">Whole godown</option>
                                        <template x-for="location in locationsFor(godown)" :key="location.id">
                                            <option :value="location.id" x-text="location.label"></option>
                                        </template>
                                    </select>
                                </div>

                                <div>
                                    <label class="field-label" for="quantity-{{ $item->id }}">Quantity *</label>
                                    <input id="quantity-{{ $item->id }}" name="quantity" type="number" step="any" min="0.000001"
                                           value="{{ $fmt($item->remainingToAllocate()) }}" required class="field">
                                </div>

                                <div>
                                    <label class="field-label" for="unit-{{ $item->id }}">Unit</label>
                                    <select id="unit-{{ $item->id }}" name="unit_id" class="field">
                                        <option value="{{ $item->stock_unit_id }}">{{ $item->stockUnit?->code }} (stock unit)</option>
                                    </select>
                                </div>

                                <div class="flex items-end">
                                    <button type="submit" class="btn-primary w-full">Reserve</button>
                                </div>
                            </div>
                        </form>
                    @elseif (! in_array($so->status, ['confirmed', 'partially_dispatched'], true))
                        <p class="text-sm text-surface-soft">Confirm the sales order before allocating stock.</p>
                    @else
                        <p class="text-sm text-surface-soft">Every remaining unit on this line is already allocated.</p>
                    @endif
                @endcan
            </x-card>
        @endforeach
    </div>
</x-app-layout>
