{{-- Mobile scrim --}}
<div class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-sm lg:hidden"
     x-show="$store.sidebar.mobileOpen" x-transition.opacity
     @click="$store.sidebar.closeMobile()" x-cloak></div>

@php
    $activeCompanyId = app(\App\Support\CurrentCompany::class)->id();
    $controlResolver = app(\App\Support\SuperAdmin\SuperAdminControlResolver::class);
    $moduleRoutePrefixes = [
        'purchase.' => 'purchase',
        'quality.' => 'quality',
        'formulas.' => 'formulas',
        'bom.' => 'bom',
        'production.' => 'production',
        'sales.' => 'sales',
        'wip.' => 'wip',
        'reports.' => 'reports',
    ];

    $liveGroups = collect($navGroups)
        ->map(function (array $group) use ($activeCompanyId, $controlResolver, $moduleRoutePrefixes) {
            $items = collect($group['items'])
                ->filter(function (array $item) use ($activeCompanyId, $controlResolver, $moduleRoutePrefixes) {
                    $route = $item['route'] ?? null;
                    if (! filled($route)) {
                        return false;
                    }

                    foreach ($moduleRoutePrefixes as $prefix => $moduleKey) {
                        if (str_starts_with($route, $prefix) && ! $controlResolver->isModuleEnabled($activeCompanyId, $moduleKey)) {
                            return false;
                        }
                    }

                    return true;
                })
                ->values();

            return $items->isEmpty() ? null : [
                'label' => $group['label'],
                'items' => $items->all(),
            ];
        })
        ->filter()
        ->values();

    $upcomingItems = collect($navGroups)
        ->flatMap(fn (array $group) => $group['items'])
        ->filter(fn (array $item) => blank($item['route'] ?? null))
        ->values();
@endphp

<aside id="erp-sidebar"
       class="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-surface-line bg-surface-card transition-[transform,width] duration-200 ease-out lg:w-64 lg:translate-x-0"
       :class="$store.sidebar.mobileOpen ? 'translate-x-0' : '-translate-x-full'">

    @php
        $studioSidebar = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)->forCompany(
            app(\App\Support\CurrentCompany::class)->id()
        );
        $brandName = $studioSidebar['branding']['display_name'] ?? config('app.name');
        $brandTagline = $studioSidebar['branding']['tagline'] ?? 'Textile ERP';
        $customMenuGroups = collect($studioSidebar['menus'] ?? [])
            ->filter(function (array $item): bool {
                if (empty($item['required_permission'])) {
                    return true;
                }

                return (bool) auth()->user()?->can($item['required_permission']);
            })
            ->groupBy('group_label');
    @endphp

    {{-- Brand --}}
    <div class="sidebar-brand flex h-16 shrink-0 items-center gap-3 border-b border-surface-line px-5">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-gradient-to-br from-brand-500 to-brand-700 text-sm font-black text-white shadow-md shadow-brand-500/30">{{ mb_substr($brandName, 0, 1) }}</span>
            <div class="sidebar-label min-w-0 leading-tight">
                <div class="truncate text-sm font-bold text-surface-ink">{{ $brandName }}</div>
                <div class="text-[11px] font-medium uppercase tracking-widest text-surface-soft">{{ $brandTagline }}</div>
            </div>
        </a>
        <button type="button"
                class="ms-auto rounded-lg p-1.5 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink lg:hidden"
                @click="$store.sidebar.closeMobile()" aria-label="Close menu">
            <x-icon name="close" :size="18" />
        </button>
    </div>

    {{-- Navigation (already permission-filtered by AppLayout::navGroups()) --}}
    <nav class="flex-1 overflow-y-auto px-3 pb-6 pt-2" aria-label="Main">
        @foreach ($liveGroups as $group)
            <div class="nav-group-label sidebar-label">{{ $group['label'] }}</div>

            <div class="space-y-0.5">
                @foreach ($group['items'] as $item)
                    @php($isActive = request()->routeIs($item['active'] ?? $item['route']))

                    <a href="{{ route($item['route']) }}"
                       title="{{ $item['label'] }}"
                       @class(['nav-item', 'is-active' => $isActive])
                       @if ($isActive) aria-current="page" @endif>
                        <x-icon :name="$item['icon'] ?? 'grid'" :size="18" />
                        <span class="sidebar-label truncate">{{ $item['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach

        @foreach ($customMenuGroups as $customGroupLabel => $customItems)
            <div class="nav-group-label sidebar-label">{{ $customGroupLabel }}</div>
            <div class="space-y-0.5">
                @foreach ($customItems as $customItem)
                    <a href="{{ $customItem['target_url'] }}"
                       title="{{ $customItem['label'] }}"
                       class="nav-item">
                        <x-icon :name="$customItem['icon'] ?? 'grid'" :size="18" />
                        <span class="sidebar-label truncate">{{ $customItem['label'] }}</span>
                    </a>
                @endforeach
            </div>
        @endforeach

        @if (auth()->user()?->hasRole('super-admin'))
            <div class="nav-group-label sidebar-label">Platform Control</div>
            <div class="space-y-0.5">
                <a href="{{ route('superadmin.index') }}"
                   title="Super-Admin Control"
                   @class(['nav-item', 'is-active' => request()->routeIs('superadmin.*')])>
                    <x-icon name="shield" :size="18" />
                    <span class="sidebar-label truncate">Super-Admin Control</span>
                </a>
            </div>
        @endif

        @if ($upcomingItems->isNotEmpty())
            <div class="sidebar-upcoming mt-5 border-t border-surface-line/70 pt-3" x-data="{ showUpcoming: false }">
                <button type="button"
                        class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-left text-[11px] font-bold uppercase tracking-[0.1em] text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                        @click="showUpcoming = ! showUpcoming"
                        :aria-expanded="showUpcoming.toString()">
                    <span>Coming soon ({{ $upcomingItems->count() }})</span>
                    <x-icon name="chevron-down" :size="15" class="transition-transform duration-150" x-bind:class="showUpcoming ? 'rotate-180' : ''" />
                </button>

                <div class="mt-1 space-y-0.5" x-show="showUpcoming" x-cloak x-transition>
                    @foreach ($upcomingItems as $item)
                        <span class="nav-item is-disabled" title="Planned for {{ $item['phase'] ?? 'a later phase' }}">
                            <x-icon :name="$item['icon'] ?? 'grid'" :size="17" />
                            <span class="truncate">{{ $item['label'] }}</span>
                            <span class="ms-auto shrink-0 whitespace-nowrap rounded-md bg-surface-muted px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-surface-soft">
                                {{ $item['phase'] ?? 'soon' }}
                            </span>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif
    </nav>

    {{-- Footer --}}
    <div class="border-t border-surface-line px-4 py-3 text-center lg:text-left">
        <p class="sidebar-label px-1 text-[11px] leading-relaxed text-surface-soft">
            {{ config('app.name') }} · v0.1 · Phase 2
        </p>
        <p class="hidden text-[10px] font-bold uppercase tracking-wider text-surface-soft/75 lg:block"
           x-show="$store.sidebar.collapsed" x-cloak>
            P2
        </p>
    </div>
</aside>
