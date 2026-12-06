<x-app-layout title="Dashboard">
    <x-page-header
        title="Dashboard"
        subtitle="Operational overview across purchase, inventory, sales and production. Tiles turn live as each module ships."
    >
        <x-slot name="actions">
            <a href="{{ route('profile.edit') }}" class="btn-secondary">Account settings</a>
        </x-slot>
    </x-page-header>

    {{-- KPI row — tiles turn live as each phase ships (PLAN.md §4) --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @if ($onHand === null)
            <x-kpi label="On-hand stock" value="—" hint="Create a company to start the ledger" icon="box" accent="inventory" />
        @else
            <x-kpi label="On-hand stock"
                   :value="rtrim(rtrim(number_format($onHand, 6, '.', ''), '0'), '.')"
                   hint="{{ $stockAddresses }} address(es) · {{ rtrim(rtrim(number_format($promised, 6, '.', ''), '0'), '.') }} reserved"
                   icon="box" accent="inventory" />
        @endif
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
                    ['Phase 3', 'Units, conversions, packages & rolls', 'success'],
                    ['Phase 4', 'Inventory ledger, balances, transfers', 'success'],
                    ['Phase 5', 'Purchase orders & goods receipt', 'success'],
                    ['Phase 7', 'Consumption formula engine & BOM', 'neutral'],
                    ['Phase 9', 'Manufacturing with excess-output allocation', 'neutral'],
                    ['Phase 10', 'Production routes, department & stage WIP', 'neutral'],
                ] as [$phase, $label, $tone])
                    <li class="flex items-center gap-3 py-3">
                        <span @class(['pill w-24 shrink-0 justify-center', 'pill-success' => $tone === 'success', 'pill-neutral' => $tone === 'neutral'])">
                            {{ $phase }}
                        </span>
                        <span class="text-sm text-surface-ink">{{ $label }}</span>
                    </li>
                @endforeach
            </ul>
        </x-card>

        <x-card title="Quick start">
            <div class="space-y-4 text-sm text-surface-soft">
                <p class="text-surface-ink">
                    Signed in as <strong>{{ auth()->user()->name }}</strong>
                    @if ($role = optional(auth()->user()->getRoleNames())->first())
                        · <span class="pill pill-info">{{ $role }}</span>
                    @endif
                </p>

                <div class="space-y-2">
                    @can('organisation.view')
                        <div class="flex items-center gap-2 rounded-xl border border-surface-line bg-surface-base/60 p-2 transition hover:border-brand-400/60 hover:bg-surface-muted">
                            <a href="{{ route('organisation.companies.index') }}" class="flex min-w-0 flex-1 items-center gap-3 p-1">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-brand-600/10 text-brand-600 dark:text-brand-400">
                                    <x-icon name="building" :size="18" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-surface-ink">Organisation setup</span>
                                    <span class="block truncate text-xs text-surface-soft">Companies, branches &amp; departments</span>
                                </span>
                            </a>
                            @can('organisation.create')
                                <a href="{{ route('organisation.companies.create') }}"
                                   data-modal-form
                                   data-modal-title="New company"
                                   data-modal-subtitle="A company owns branches, departments and sections."
                                   title="Quick create company"
                                   aria-label="New company"
                                   class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-surface-line bg-surface-card text-surface-soft transition hover:border-brand-500/50 hover:text-brand-600 dark:hover:text-brand-400">
                                    <x-icon name="plus" :size="15" />
                                </a>
                            @endcan
                        </div>
                    @endcan

                    @can('masters.view')
                        <div class="flex items-center gap-2 rounded-xl border border-surface-line bg-surface-base/60 p-2 transition hover:border-brand-400/60 hover:bg-surface-muted">
                            <a href="{{ route('masters.products.index') }}" class="flex min-w-0 flex-1 items-center gap-3 p-1">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-teal-600/10 text-teal-600 dark:text-teal-400">
                                    <x-icon name="tag" :size="18" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-surface-ink">Products &amp; variants</span>
                                    <span class="block truncate text-xs text-surface-soft">Catalog, attributes &amp; SKUs</span>
                                </span>
                            </a>
                            @can('masters.create')
                                <a href="{{ route('masters.products.create') }}"
                                   data-modal-form
                                   data-modal-title="New product"
                                   data-modal-subtitle="Products belong to the active company."
                                   data-modal-size="4xl"
                                   title="Quick create product"
                                   aria-label="New product"
                                   class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-surface-line bg-surface-card text-surface-soft transition hover:border-brand-500/50 hover:text-brand-600 dark:hover:text-brand-400">
                                    <x-icon name="plus" :size="15" />
                                </a>
                            @endcan
                        </div>

                        <div class="flex items-center gap-2 rounded-xl border border-surface-line bg-surface-base/60 p-2 transition hover:border-brand-400/60 hover:bg-surface-muted">
                            <a href="{{ route('masters.suppliers.index') }}" class="flex min-w-0 flex-1 items-center gap-3 p-1">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-sky-600/10 text-sky-600 dark:text-sky-400">
                                    <x-icon name="cart" :size="18" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-surface-ink">Suppliers &amp; customers</span>
                                    <span class="block truncate text-xs text-surface-soft">Trading partners &amp; contacts</span>
                                </span>
                            </a>
                            @can('masters.create')
                                <a href="{{ route('masters.suppliers.create') }}"
                                   data-modal-form
                                   data-modal-title="New supplier"
                                   data-modal-subtitle="Suppliers belong to the active company."
                                   title="Quick create supplier"
                                   aria-label="New supplier"
                                   class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-surface-line bg-surface-card text-surface-soft transition hover:border-brand-500/50 hover:text-brand-600 dark:hover:text-brand-400">
                                    <x-icon name="plus" :size="15" />
                                </a>
                            @endcan
                        </div>
                    @endcan
                </div>

                <div class="rounded-xl border border-dashed border-surface-line bg-surface-muted/40 px-3.5 py-2.5 text-xs text-surface-soft">
                    <strong class="text-surface-ink">Next up:</strong> Quality (Phase 6) — inspection criteria, measured results and hold disposition.
                </div>
            </div>
        </x-card>
    </div>
</x-app-layout>
