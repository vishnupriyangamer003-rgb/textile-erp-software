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
<x-app-layout title="Stock">
    <x-page-header
        title="Stock enquiry"
        subtitle="Stock on hand at each address — every number is the running total of its own movement history."
    >
        <x-slot name="actions">
            @can('inventory.view')
                <a href="{{ route('inventory.movements.index') }}" class="btn-secondary">
                    <x-icon name="history" :size="16" /> Movement journal
                </a>
            @endcan
            @can('inventory.adjust')
                <a href="{{ route('inventory.adjustments.create') }}" class="btn-primary">
                    <x-icon name="sliders" :size="16" /> Post adjustment
                </a>
            @endcan
        </x-slot>
    </x-page-header>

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
                    <a href="{{ route('inventory.stock.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($balances->isEmpty())
            <x-empty
                title="No stock balances yet"
                description="Balances appear the moment stock is received against a godown — post an adjustment or transfer a package to get started."
                icon="box"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Product</th>
                        <th>Variant</th>
                        <th>Godown</th>
                        <th>Location</th>
                        <th class="text-right">On hand <x-help-tip term="On hand" /></th>
                        <th class="text-right">Reserved <x-help-tip term="Reserved" /></th>
                        <th class="text-right">Available <x-help-tip term="Available" /></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($balances as $balance)
                        <tr>
                            <td>
                                <span class="font-mono text-xs font-semibold text-surface-soft">{{ $balance->product?->code }}</span>
                                <span class="ml-2 font-semibold">{{ $balance->product?->name }}</span>
                            </td>
                            <td class="text-surface-soft">{{ $balance->variant?->sku ?? '—' }}</td>
                            <td>{{ $balance->godown?->code }}</td>
                            <td class="text-surface-soft">{{ $balance->location?->code ?? '—' }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format((float) $balance->quantity, 6, '.', ''), '0'), '.') }}</td>
                            <td class="num text-surface-soft">{{ rtrim(rtrim(number_format((float) $balance->reserved, 6, '.', ''), '0'), '.') }}</td>
                            <td class="num font-semibold {{ $balance->available() < 0 ? 'text-rose-600' : '' }}">
                                {{ rtrim(rtrim(number_format($balance->available(), 6, '.', ''), '0'), '.') }}
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $balances->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
