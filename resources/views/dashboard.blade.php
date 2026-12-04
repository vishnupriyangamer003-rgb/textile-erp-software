<x-app-layout title="Dashboard">
    <x-page-header
        title="Dashboard"
        subtitle="Operational overview across purchase, inventory, sales and production. Tiles turn live as each module ships."
    >
        <x-slot name="actions">
            <a href="{{ route('profile.edit') }}" class="btn-secondary">Account settings</a>
        </x-slot>
    </x-page-header>

    {{-- KPI row — values populate from Phase 4 onwards (PLAN.md §4) --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-kpi label="On-hand stock" value="—" hint="Inventory ledger · Phase 4" icon="box" accent="inventory" />
        <x-kpi label="Pending receipts" value="—" hint="Purchase orders & receipts · Phase 5" icon="cart" accent="purchase" />
        <x-kpi label="Work in progress" value="—" hint="WIP & routes · Phase 10" icon="route" accent="production" />
        <x-kpi label="Open sales orders" value="—" hint="Sales · Phase 8" icon="receipt" accent="sales" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-card title="Module delivery plan" class="lg:col-span-2">
            <ul class="divide-y divide-surface-line/70">
                @foreach ([
                    ['Phase 1', 'Shell, auth, RBAC, design system', 'success'],
                    ['Phase 2', 'Dynamic masters: products, attributes, variants', 'success'],
                    ['Phase 3', 'Units, conversions, packages & rolls', 'neutral'],
                    ['Phase 4', 'Inventory ledger, balances, transfers', 'neutral'],
                    ['Phase 5', 'Purchase orders & goods receipt', 'neutral'],
                    ['Phase 7', 'Consumption formula engine & BOM', 'neutral'],
                    ['Phase 9', 'Manufacturing with excess-output allocation', 'neutral'],
                    ['Phase 10', 'Production routes, department & stage WIP', 'neutral'],
                ] as [$phase, $label, $tone])
                    <li class="flex items-center gap-3 py-3">
                        <span @class(['pill w-24 justify-center', 'pill-success' => $tone === 'success', 'pill-neutral' => $tone === 'neutral'])">
                            {{ $phase }}
                        </span>
                        <span class="text-sm text-surface-ink">{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>

        <x-card title="Quick start">
            <div class="space-y-3 text-sm text-surface-soft">
                <p class="text-surface-ink">
                    Signed in as <strong>{{ auth()->user()->name }}</strong>
                    @if ($role = optional(auth()->user()->getRoleNames())->first())
                        · <span class="pill pill-info">{{ $role }}</span>
                    @endif
                </p>

                <x-empty
                    title="Units & packaging are next"
                    description="Dynamic masters are ready — Phase 3 adds measurement units, conversions and variable packages/rolls."
                    icon="ruler"
                />
            </div>
        </x-card>
    </div>
</x-app-layout>
