<x-app-layout title="WIP — {{ $order->order_number }}">
    <x-page-header
        title="{{ $order->order_number }}"
        subtitle="{{ $order->product?->name ?? 'Manufacturing order' }} · planned {{ $order->planned_quantity }} · {{ ucwords(str_replace('_', ' ', $order->status)) }}"
    >
        <x-slot name="actions">
            <a href="{{ route('wip.board.index') }}" class="btn-secondary">WIP board</a>
            @can('production.view')
                <a href="{{ route('production.orders.show', $order) }}" class="btn-secondary">Order</a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('wip._tabs')

    @if (! $hasWip)
        <x-card title="Stage by stage">
            <x-empty
                title="This order has not put a batch on the floor yet"
                description="Starting the order posts its planned quantity at stage one — then every move shows up here."
                icon="inbox"
            />
        </x-card>
    @else
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-kpi label="Ageing on the floor" :value="$ageingDays.' day(s)'" hint="since the oldest open entry" />
            <x-kpi label="Positions holding WIP" :value="(string) count($balances)" hint="stage × department" />
            <x-kpi label="Stages" :value="(string) count($summary)" />
            <x-kpi label="Planned" :value="(string) $order->planned_quantity" :hint="$order->stockUnit?->code ?? null" />
        </div>

        <x-card title="Stage by stage" :pad="false">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Stage</th>
                        <th>Status</th>
                        <th class="text-right">Good</th>
                        <th class="text-right">Rework</th>
                        <th class="text-right">Rejected</th>
                        <th class="text-right">Scrap</th>
                        <th class="text-right">Positions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($summary as $stage)
                        <tr>
                            <td class="font-semibold">{{ $stage['name'] }}</td>
                            <td class="text-surface-soft">{{ ucwords(str_replace('_', ' ', $stage['status'])) }}</td>
                            <td class="text-right num">{{ $stage['good'] }}</td>
                            <td class="text-right num">{{ $stage['rework'] }}</td>
                            <td class="text-right num">{{ $stage['rejected'] }}</td>
                            <td class="text-right num">{{ $stage['scrap'] }}</td>
                            <td class="text-right num">{{ $stage['positions'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="px-4 py-3 text-xs text-surface-soft">
                Equation behind every row: <span class="font-semibold text-surface-ink">good WIP = entered − moved out − output − rejected − scrapped</span>
                — the numbers are the derived balance, always equal to the sum of the immutable ledger rows behind them.
            </p>
        </x-card>

        <div class="mt-6">
            <x-card title="Positions (stage × department)" :pad="false">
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
                            <th class="text-right">Ageing (days)</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($balances as $position)
                            <tr>
                                <td class="font-semibold">{{ $position['stage'] }}</td>
                                <td class="text-surface-soft">{{ $position['department'] }}</td>
                                <td class="text-right num">{{ $position['good'] }}</td>
                                <td class="text-right num">{{ $position['rework'] }}</td>
                                <td class="text-right num">{{ $position['rejected'] }}</td>
                                <td class="text-right num">{{ $position['scrap'] }}</td>
                                <td class="text-right num">{{ $position['ageing_days'] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    @endif
</x-app-layout>
