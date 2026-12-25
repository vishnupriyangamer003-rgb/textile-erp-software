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
<x-app-layout title="Production routes">
    <x-page-header
        title="Production routes"
        subtitle="The stage sequence an order walks. A route is snapshotted onto every new order at creation, so editing a route only affects future orders."
    >
        <x-slot name="actions">
            <a href="{{ route('wip.board.index') }}" class="btn-secondary">WIP board</a>
            @can('wip.create')
                <a href="{{ route('wip.routes.create') }}" class="btn-primary">New route</a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('wip._tabs')

    <x-list-search :term="$term" placeholder="Search route code or name…" label="Search production routes" />

    <x-card title="Configured routes" :pad="false">
        @if ($routes->isEmpty() && $term !== '')
            <x-empty
                title="No routes match '{{ $term }}'"
                description="Check the spelling, or clear the search to see every route."
                icon="search"
            />
        @elseif ($routes->isEmpty())
            <x-empty
                title="No routes configured"
                description="Orders fall back to your company's stage list (or a single default 'Production' stage) until you define a route here."
                icon="route"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Applies to</th>
                        <th class="text-right">Stages</th>
                        <th class="text-right">Orders</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($routes as $route)
                        @php
                            $appliesLabel = match ($route->applies_to) {
                                \App\Models\ProductionRoute::APPLIES_VARIANT => 'Variant: '.($route->variant?->sku ?? '—'),
                                \App\Models\ProductionRoute::APPLIES_PRODUCT => 'Product: '.($route->product?->name ?? '—'),
                                \App\Models\ProductionRoute::APPLIES_PRODUCT_TYPE => 'Type: '.($route->productType?->name ?? '—'),
                                \App\Models\ProductionRoute::APPLIES_PROCESS => 'Process: '.($route->department?->name ?? '—'),
                                default => 'Everything',
                            };
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('wip.routes.show', $route) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline dark:text-brand-300">
                                    {{ $route->code }}
                                </a>
                            </td>
                            <td class="font-semibold">
                                <a href="{{ route('wip.routes.show', $route) }}" class="hover:underline">{{ $route->name }}</a>
                                @if ($route->is_default)
                                    <span class="ml-1.5 rounded bg-brand-600/10 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">default</span>
                                @endif
                            </td>
                            <td class="text-surface-soft">{{ $appliesLabel }}</td>
                            <td class="text-right num">{{ $route->stage_count }}</td>
                            <td class="text-right num">{{ $route->order_count }}</td>
                            <td>
                                @if ($route->is_active)
                                    <span class="text-emerald-600 dark:text-emerald-400">Active</span>
                                @else
                                    <span class="text-surface-soft">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1.5">
                                    <a href="{{ route('wip.routes.show', $route) }}" class="btn-secondary py-1 text-xs">View</a>
                                    @can('wip.update')
                                        <a href="{{ route('wip.routes.edit', $route) }}" class="btn-secondary py-1 text-xs">Edit</a>
                                        <form method="post" action="{{ route('wip.routes.destroy', $route) }}"
                                              data-confirm="Delete route {{ $route->code }}?{{ $route->order_count > 0 ? ' It is used by orders — deactivate it instead.' : '' }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $route->code }}"
                                                    aria-label="Delete {{ $route->code }}"
                                                    class="btn-icon-danger">
                                                <x-icon name="trash" :size="16" />
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-app-layout>
