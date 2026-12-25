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
<x-app-layout title="Floor Progress (WIP)">
    <x-page-header
        title="Floor Progress (WIP)"
        subtitle="Where is the unfinished cloth right now? One row per stage × department — the two dimensions that key a WIP balance."
    >
        <x-slot name="actions">
            @can('wip.create')
                <a href="{{ route('wip.routes.index') }}" class="btn-secondary">Routes</a>
            @endcan
        </x-slot>
    </x-page-header>

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        <x-help-tip term="WIP" /> here means cloth on the floor — each row is a stage × department bucket valued at standard cost, swept on order close.
    </p>

    @include('wip._tabs')

    <x-list-search :term="$term" placeholder="Search stage or department…" label="Search WIP board" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <x-kpi label="Good WIP" :value="number_format($totals['good'], 6)" />
        <x-kpi label="In rework" :value="number_format($totals['rework'], 6)" />
        <x-kpi label="Rejected" :value="number_format($totals['rejected'], 6)" />
        <x-kpi label="Scrapped" :value="number_format($totals['scrap'], 6)" />
        <x-kpi label="Orders on the floor" :value="(string) $totals['orders']" />
    </div>

    <x-card title="Stage × department" :pad="false">
        @if ($rows === [])
            <x-empty
                title="Nothing on the floor yet"
                description="Start a manufacturing order and its planned batch appears here the moment it hits stage one."
                icon="inbox"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Stage</th>
                        <th>Department</th>
                        <th class="text-right">Good</th>
                        <th class="text-right">Rework</th>
                        <th class="text-right">Rejected</th>
                        <th class="text-right">Scrap</th>
                        <th class="text-right">Orders</th>
                        <th class="text-right">Oldest (days)</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="font-semibold">{{ $row['stage'] }}</td>
                            <td class="text-surface-soft">{{ $row['department'] }}</td>
                            <td class="text-right num">{{ $row['good'] }}</td>
                            <td class="text-right num">{{ $row['rework'] }}</td>
                            <td class="text-right num">{{ $row['rejected'] }}</td>
                            <td class="text-right num">{{ $row['scrap'] }}</td>
                            <td class="text-right num">{{ $row['orders'] }}</td>
                            <td class="text-right num">{{ $row['oldest_days'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                    <tr class="font-bold">
                        <td>Total</td>
                        <td></td>
                        <td class="text-right num">{{ $totals['good'] }}</td>
                        <td class="text-right num">{{ $totals['rework'] }}</td>
                        <td class="text-right num">{{ $totals['rejected'] }}</td>
                        <td class="text-right num">{{ $totals['scrap'] }}</td>
                        <td class="text-right num">{{ $totals['orders'] }}</td>
                        <td></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
            <p class="px-4 py-3 text-xs text-surface-soft">
                Quantities are in each order's stock unit (one unit per order — PLAN decision D2).
                Godown and location stay out of this view on purpose: they annotate where material
                physically sat, they never key a balance.
            </p>
        @endif
    </x-card>
</x-app-layout>
