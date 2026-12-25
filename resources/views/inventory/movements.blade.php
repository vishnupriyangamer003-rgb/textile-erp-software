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
<x-app-layout title="Movement journal">
    <x-page-header
        title="Movement journal"
        subtitle="Stock history — signed quantities, balance before → after, who posted and why. Rows can never be edited or deleted."
    >
        <x-slot name="actions">
            <a href="{{ route('inventory.stock.index') }}" class="btn-secondary">Back to stock</a>
        </x-slot>
    </x-page-header>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search product…"
                       class="field py-1.5 max-w-xs" aria-label="Search products">
                <select name="type" class="field py-1.5 max-w-xs" aria-label="Filter by movement type">
                    <option value="">All types</option>
                    @foreach ($types as $movementType)
                        <option value="{{ $movementType }}" @selected($type === $movementType)>
                            {{ ucfirst(str_replace('_', ' ', $movementType)) }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn-secondary">Filter</button>
                @if ($term !== '' || $type !== '')
                    <a href="{{ route('inventory.movements.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($movements->isEmpty())
            <x-empty
                title="The journal is empty"
                description="Every receipt, issue, transfer, correction and reservation lands here — in the order it happened."
                icon="history"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>When</th>
                        <th>Type</th>
                        <th>Product</th>
                        <th>Address</th>
                        <th class="text-right">Quantity</th>
                        <th class="text-right">Balance</th>
                        <th>Reference / reason</th>
                        <th>By</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($movements as $movement)
                        <tr>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $movement->created_at?->format('Y-m-d H:i') }}</td>
                            <td>
                                <span class="pill {{ $movement->quantity >= 0 ? 'pill-success' : 'pill-neutral' }}">
                                    {{ ucfirst(str_replace('_', ' ', $movement->movement_type)) }}
                                </span>
                            </td>
                            <td>
                                <span class="font-mono text-xs font-semibold text-surface-soft">{{ $movement->product?->code }}</span>
                                <span class="ml-2">{{ $movement->variant?->sku ?: $movement->product?->name }}</span>
                            </td>
                            <td class="text-surface-soft">
                                {{ $movement->godown?->code }}{{ $movement->location?->code ? ' · '.$movement->location->code : '' }}
                            </td>
                            <td class="num font-semibold {{ $movement->quantity < 0 ? 'text-rose-600' : '' }}">
                                {{ ($movement->quantity > 0 ? '+' : '').rtrim(rtrim(number_format((float) $movement->quantity, 6, '.', ''), '0'), '.') }}
                            </td>
                            <td class="num text-surface-soft">
                                {{ rtrim(rtrim(number_format((float) $movement->balance_before, 6, '.', ''), '0'), '.') }}
                                →
                                {{ rtrim(rtrim(number_format((float) $movement->balance_after, 6, '.', ''), '0'), '.') }}
                            </td>
                            <td class="text-surface-soft">
                                {{ $movement->reference ?: '—' }}
                                @if ($movement->reason)
                                    <span class="block text-xs">{{ $movement->reason }}</span>
                                @endif
                            </td>
                            <td class="text-surface-soft">{{ $movement->user?->username ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $movements->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
