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
<x-app-layout title="Dashboard">
    <x-page-header
        title="Dashboard"
        subtitle="See your entire textile mill in plain words — stock on hand, open deliveries, factory job cards, and buyer orders at a glance."
    >
        <x-slot name="actions">
            <a href="{{ route('onboarding.index') }}" class="btn-secondary">Setup wizard</a>
            <a href="{{ route('profile.edit') }}" class="btn-secondary">Account settings</a>
        </x-slot>
    </x-page-header>

    @php
        // Phase 29.4 — split the company widgets by dashboard area. `is_visible`
        // hides a tile without deleting it; order comes from sort_order (the
        // Studio layout builder writes it, the resolver returns it).
        $studioWidgets = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)->forCompany(
            app(\App\Support\CurrentCompany::class)->id()
        )['widgets'] ?? [];
        $kpiWidgets = array_values(array_filter($studioWidgets, fn (array $w): bool => ($w['area'] ?? 'widget') === 'kpi' && ($w['is_visible'] ?? true)));
        $gridWidgets = array_values(array_filter($studioWidgets, fn (array $w): bool => ($w['area'] ?? 'widget') !== 'kpi' && ($w['is_visible'] ?? true)));
        $widgetSpanClass = static fn (array $w): string => match (min(3, max(1, (int) ($w['column_span'] ?? 1)))) {
            2 => 'md:col-span-2',
            3 => 'md:col-span-2 xl:col-span-3',
            default => '',
        };
    @endphp

    {{-- Live KPI row — strictly read-only operational counts for the active
         company, followed by any company tiles pinned to the KPI area. --}}
    <div class="erp-stagger grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @if ($onHand === null)
            <x-kpi label="On-hand stock" value="—" hint="Add a company to start recording stock" icon="box" accent="inventory" />
        @else
            <x-kpi label="On-hand stock"
                   :value="rtrim(rtrim(number_format($onHand, 6, '.', ''), '0'), '.')"
                   hint="{{ $stockAddresses }} address(es) · {{ rtrim(rtrim(number_format($promised, 6, '.', ''), '0'), '.') }} reserved"
                   icon="box" accent="inventory" />
        @endif

        @if ($pendingReceipts === null)
            <x-kpi label="Pending receipts" value="—" hint="Approved POs awaiting delivery" icon="cart" accent="brand" />
        @else
            <x-kpi label="Pending receipts" :value="(string) $pendingReceipts" hint="Approved POs awaiting delivery" icon="cart" accent="brand" />
        @endif

        @if ($workInProgress === null)
            <x-kpi label="Work in progress" value="—" hint="Draft & active factory job cards" icon="route" accent="production" />
        @else
            <x-kpi label="Work in progress" :value="(string) $workInProgress" hint="Draft & active factory job cards" icon="route" accent="production" />
        @endif

        @if ($openSalesOrders === null)
            <x-kpi label="Open sales orders" value="—" hint="Confirmed buyer orders to ship" icon="receipt" accent="sales" />
        @else
            <x-kpi label="Open sales orders" :value="(string) $openSalesOrders" hint="Confirmed buyer orders to ship" icon="receipt" accent="sales" />
        @endif

        @foreach ($kpiWidgets as $widget)
            <div class="erp-card p-4 flex flex-col justify-between gap-3">
                <div>
                    <div class="text-sm font-bold text-surface-ink">{{ $widget['title'] }}</div>
                    <p class="mt-1 text-xs text-surface-soft">{{ $widget['body'] }}</p>
                </div>
                @if (! empty($widget['link_url']))
                    <div>
                        <a href="{{ $widget['link_url'] }}" class="btn-secondary !py-1 !px-3 !text-xs">
                            {{ $widget['link_label'] ?: 'Open' }}
                        </a>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    @if (! empty($gridWidgets))
        <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($gridWidgets as $widget)
                @php
                    $borderTone = match ($widget['tone'] ?? 'info') {
                        'success' => 'border-s-emerald-500',
                        'warning' => 'border-s-amber-500',
                        'brand' => 'border-s-brand-500',
                        default => 'border-s-sky-500',
                    };
                @endphp
                <div class="erp-card border-s-4 {{ $borderTone }} {{ $widgetSpanClass($widget) }} p-4 flex flex-col justify-between gap-3">
                    <div>
                        <div class="text-sm font-bold text-surface-ink">{{ $widget['title'] }}</div>
                        <p class="mt-1 text-xs text-surface-soft">{{ $widget['body'] }}</p>
                    </div>
                    @if (! empty($widget['link_url']))
                        <div>
                            <a href="{{ $widget['link_url'] }}" class="btn-secondary !py-1 !px-3 !text-xs">
                                {{ $widget['link_label'] ?: 'Open' }}
                            </a>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-card title="How Your Mill Runs — Step by Step" class="lg:col-span-2">
            <div class="mb-4 flex items-center justify-between gap-3">
                <p class="text-xs text-surface-soft">
                    Follow material from the supplier gate all the way to the buyer's truck. Click any step your role can access to open it directly.
                </p>
                <div x-show="$store.motion.enabled" x-cloak class="hidden h-9 w-9 shrink-0 overflow-hidden rounded-lg bg-brand-500/10 p-1 sm:block" aria-hidden="true">
                    <lottie-player src="{{ asset('assets/lottie/stitch.json') }}" background="transparent" speed="1" style="width: 100%; height: 100%;" loop autoplay></lottie-player>
                </div>
            </div>

            @php
                $millSteps = [
                    [
                        'step' => 'Step 1',
                        'title' => 'Buy Raw Material',
                        'summary' => 'Raise a Purchase Order and receive yarn or grey fabric into racks (GRN).',
                        'route' => 'purchase.orders.index',
                        'permission' => 'purchase.view',
                        'icon' => 'cart',
                        'tone' => 'bg-sky-500/10 text-sky-600 dark:text-sky-300',
                    ],
                    [
                        'step' => 'Step 2',
                        'title' => 'Check Quality First',
                        'summary' => 'Keep suspect deliveries in QA Hold until Quality releases, reworks, or rejects them.',
                        'route' => 'quality.inspections.index',
                        'permission' => 'quality.view',
                        'icon' => 'shield',
                        'tone' => 'bg-cyan-500/10 text-cyan-600 dark:text-cyan-300',
                    ],
                    [
                        'step' => 'Step 3',
                        'title' => 'Store & Track Rolls',
                        'summary' => 'See exact on-hand, promised, and free quantities across every godown, rack, and roll.',
                        'route' => 'inventory.stock.index',
                        'permission' => 'inventory.view',
                        'icon' => 'box',
                        'tone' => 'bg-teal-500/10 text-teal-600 dark:text-teal-300',
                    ],
                    [
                        'step' => 'Step 4',
                        'title' => 'Set Recipes & BOM',
                        'summary' => 'Calculate exact yarn, dye, and wastage needed before cutting or starting a machine.',
                        'route' => 'bom.index',
                        'permission' => 'bom.view',
                        'icon' => 'function',
                        'tone' => 'bg-violet-500/10 text-violet-600 dark:text-violet-300',
                    ],
                    [
                        'step' => 'Step 5',
                        'title' => 'Run Production',
                        'summary' => 'Issue yarn to job cards, track returns & wastage, and receive finished fabric into store.',
                        'route' => 'production.orders.index',
                        'permission' => 'production.view',
                        'icon' => 'cog',
                        'tone' => 'bg-amber-500/10 text-amber-600 dark:text-amber-300',
                    ],
                    [
                        'step' => 'Step 6',
                        'title' => 'Reserve & Dispatch',
                        'summary' => 'Check free stock for buyer orders, lock rolls for them, and dispatch trucks cleanly.',
                        'route' => 'sales.orders.index',
                        'permission' => 'sales.view',
                        'icon' => 'receipt',
                        'tone' => 'bg-rose-500/10 text-rose-600 dark:text-rose-300',
                    ],
                ];
            @endphp

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($millSteps as $item)
                    @php($canOpen = auth()->user()->can($item['permission']))
                    @if ($canOpen)
                        <a href="{{ route($item['route']) }}"
                           class="group flex items-start gap-3 rounded-xl border border-surface-line bg-surface-base/60 p-3.5 transition hover:border-brand-400/70 hover:bg-surface-muted">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg {{ $item['tone'] }}">
                                <x-icon :name="$item['icon']" :size="19" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">{{ $item['step'] }}</span>
                                    <span class="pill pill-success">Live</span>
                                </span>
                                <span class="mt-0.5 block text-sm font-bold text-surface-ink group-hover:text-brand-600 dark:group-hover:text-brand-400">
                                    {{ $item['title'] }}
                                </span>
                                <span class="mt-1 block text-xs leading-relaxed text-surface-soft">{{ $item['summary'] }}</span>
                            </span>
                        </a>
                    @else
                        <div class="flex items-start gap-3 rounded-xl border border-surface-line/70 bg-surface-base/40 p-3.5 opacity-80">
                            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg {{ $item['tone'] }}">
                                <x-icon :name="$item['icon']" :size="19" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">{{ $item['step'] }}</span>
                                    <span class="pill pill-neutral">View restricted</span>
                                </span>
                                <span class="mt-0.5 block text-sm font-bold text-surface-ink">{{ $item['title'] }}</span>
                                <span class="mt-1 block text-xs leading-relaxed text-surface-soft">{{ $item['summary'] }}</span>
                            </span>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="mt-4 rounded-xl border border-dashed border-surface-line bg-surface-muted/40 px-4 py-3 text-xs text-surface-soft">
                <strong class="text-surface-ink">Coming next on the roadmap:</strong>
                Phase 10 (Department &amp; Stage WIP Routes) · Phase 11 (Reports &amp; Approvals) · Phase 12 (Security &amp; Team UAT) · Phases 13–15 (Zero-Jargon UI Hints, `Ctrl+K` Global Search / QR Slips &amp; Guided Yarn-to-Buyer Traceability).
            </div>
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

                    @can('production.view')
                        <div class="flex items-center gap-2 rounded-xl border border-surface-line bg-surface-base/60 p-2 transition hover:border-brand-400/60 hover:bg-surface-muted">
                            <a href="{{ route('production.orders.index') }}" class="flex min-w-0 flex-1 items-center gap-3 p-1">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-300">
                                    <x-icon name="cog" :size="18" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-surface-ink">Factory job cards</span>
                                    <span class="block truncate text-xs text-surface-soft">Start manufacturing &amp; record output</span>
                                </span>
                            </a>
                            @can('production.create')
                                <a href="{{ route('production.orders.create') }}"
                                   title="New production order"
                                   aria-label="New production order"
                                   class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-surface-line bg-surface-card text-surface-soft transition hover:border-brand-500/50 hover:text-brand-600 dark:hover:text-brand-400">
                                    <x-icon name="plus" :size="15" />
                                </a>
                            @endcan
                        </div>
                    @endcan

                    @can('sales.view')
                        <div class="flex items-center gap-2 rounded-xl border border-surface-line bg-surface-base/60 p-2 transition hover:border-brand-400/60 hover:bg-surface-muted">
                            <a href="{{ route('sales.orders.index') }}" class="flex min-w-0 flex-1 items-center gap-3 p-1">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-rose-500/10 text-rose-600 dark:text-rose-300">
                                    <x-icon name="receipt" :size="18" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-surface-ink">Buyer orders &amp; dispatch</span>
                                    <span class="block truncate text-xs text-surface-soft">Promise free stock &amp; ship goods</span>
                                </span>
                            </a>
                            @can('sales.create')
                                <a href="{{ route('sales.orders.create') }}"
                                   title="New sales order"
                                   aria-label="New sales order"
                                   class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-surface-line bg-surface-card text-surface-soft transition hover:border-brand-500/50 hover:text-brand-600 dark:hover:text-brand-400">
                                    <x-icon name="plus" :size="15" />
                                </a>
                            @endcan
                        </div>
                    @endcan
                </div>

                <div class="rounded-xl border border-dashed border-surface-line bg-surface-muted/40 px-3.5 py-2.5 text-xs text-surface-soft">
                    <strong class="text-surface-ink">Live status:</strong> Phases 0–9 are active end-to-end. <strong class="text-surface-ink">Next up:</strong> Phase 10 (Department &amp; Stage WIP Routes).
                </div>
            </div>
        </x-card>
    </div>
</x-app-layout>
