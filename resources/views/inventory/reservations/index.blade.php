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
<x-app-layout title="Reservations">
    <x-page-header
        title="Reservations"
        subtitle="Stock promised but still on the shelf: a reservation shrinks available (on-hand − reserved) and never touches on-hand, so sales can promise what production has not issued yet."
    >
        <x-slot name="actions">
            @can('inventory.view')
                <a href="{{ route('inventory.stock.index') }}" class="btn-secondary">
                    <x-icon name="box" :size="16" /> Stock enquiry
                </a>
            @endcan
            @can('inventory.adjust')
                <a href="{{ route('inventory.reservations.create') }}" class="btn-primary">
                    <x-icon name="receipt" :size="16" /> Reserve stock
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        <x-kpi label="Promised" :value="rtrim(rtrim(number_format($promised, 6, '.', ''), '0'), '.')"
               hint="Reserved across {{ $addresses }} address(es)" icon="receipt" accent="sales" />
        <x-kpi label="Open reservations" :value="(string) $addresses"
               hint="Addresses holding a promise" icon="box" accent="inventory" />
        <x-kpi label="How it behaves" value="Available ↓"
               hint="On-hand stays put — releasing puts it back" icon="sliders" accent="production" />
    </div>

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        A <x-help-tip term="Reservation" /> shrinks Available only — On hand never moves, so a promise can always be released.
    </p>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search product code or name…"
                       class="field py-1.5 max-w-xs" aria-label="Search products">
                <select name="godown_id" class="field py-1.5 max-w-xs" aria-label="Filter by godown">
                    <option value="">All godowns</option>
                    @foreach ($godowns as $godown)
                        <option value="{{ $godown->id }}" @selected((string) request('godown_id') === (string) $godown->id)>
                            {{ $godown->code }} — {{ $godown->name }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || request('godown_id'))
                    <a href="{{ route('inventory.reservations.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($reservations->isEmpty())
            <x-empty
                title="No open reservations"
                description="Nothing is promised yet — reserve stock to hold it for a sales order while production catches up."
                icon="receipt"
            >
                <x-slot name="action">
                    @can('inventory.adjust')
                        <a href="{{ route('inventory.reservations.create') }}" class="btn-primary">Reserve stock</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Variant</th>
                        <th>Godown</th>
                        <th>Location</th>
                        <th class="text-right">On hand</th>
                        <th class="text-right">Reserved</th>
                        <th class="text-right">Available</th>
                        @can('inventory.adjust')
                            <th class="text-right">Release</th>
                        @endcan
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($reservations as $balance)
                        <tr>
                            <td>
                                <span class="font-mono text-xs font-semibold text-surface-soft">{{ $balance->product?->code }}</span>
                                <span class="ml-2 font-semibold">{{ $balance->product?->name }}</span>
                            </td>
                            <td class="text-surface-soft">{{ $balance->variant?->sku ?? '—' }}</td>
                            <td>{{ $balance->godown?->code }}</td>
                            <td class="text-surface-soft">{{ $balance->location?->code ?? '—' }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format((float) $balance->quantity, 6, '.', ''), '0'), '.') }}</td>
                            <td class="num font-semibold text-amber-600 dark:text-amber-400">
                                {{ rtrim(rtrim(number_format((float) $balance->reserved, 6, '.', ''), '0'), '.') }}
                            </td>
                            <td class="num">{{ rtrim(rtrim(number_format($balance->available(), 6, '.', ''), '0'), '.') }}</td>
                            @can('inventory.adjust')
                                <td class="text-right">
                                    {{-- One <form> per row inside a <td>, never wrapping <tr> (gotcha 8). --}}
                                    <form id="rf-{{ $balance->id }}" method="post"
                                          action="{{ route('inventory.reservations.release', $balance) }}"
                                          data-confirm="Release this reservation back to available stock?"
                                          class="flex items-center justify-end gap-2">
                                        @csrf
                                        <input type="number" name="quantity" step="any" min="0.000001"
                                               max="{{ (float) $balance->reserved }}"
                                               value="{{ (float) $balance->reserved }}"
                                               class="field w-28 py-1 text-right" required
                                               aria-label="Quantity to release"
                                               title="At most the {{ rtrim(rtrim(number_format((float) $balance->reserved, 6, '.', ''), '0'), '.') }} reserved here">
                                        <button type="submit" class="btn-secondary py-1">
                                            Release
                                        </button>
                                    </form>
                                </td>
                            @endcan
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $reservations->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
