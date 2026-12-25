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

    $currentUser = auth()->user();
    $liveGroups = collect($navGroups)
        ->map(function (array $group) use ($activeCompanyId, $controlResolver, $moduleRoutePrefixes, $currentUser) {
            $items = collect($group['items'])
                ->filter(function (array $item) use ($activeCompanyId, $controlResolver, $moduleRoutePrefixes, $currentUser) {
                    $route = $item['route'] ?? null;
                    if (! filled($route)) {
                        return false;
                    }

                    if (! empty($item['exclude_roles']) && $currentUser?->hasAnyRole($item['exclude_roles'])) {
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
        <a href="{{ request()->routeIs('superadmin.*') ? route('superadmin.index') : route('dashboard') }}" class="flex min-w-0 items-center gap-3">
            @if (request()->routeIs('superadmin.*'))
                <img src="{{ asset('assets/developer-logo.png') }}"
                     alt="Developer Logo"
                     width="36"
                     height="36"
                     class="h-9 w-9 shrink-0 rounded-xl border border-amber-400/35 bg-[#121212] object-cover shadow-md" />
            @else
                <span class="brand-badge grid h-9 w-9 shrink-0 place-items-center rounded-lg text-sm font-black text-white shadow-md">{{ mb_substr($brandName, 0, 1) }}</span>
            @endif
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

    {{-- Navigation (already permission-filtered by AppLayout::navGroups()).

         Menu search (PLAN Phase 21.1) runs entirely client-side over these
         already-rendered, permission-gated items: it only hides and shows
         what the server decided this user may see, so a hidden route can
         never be revealed by searching for it. --}}
    <nav class="flex-1 overflow-y-auto px-3 pb-6 pt-2" aria-label="Main"
         x-data="{
             q: '',
             noMatch: false,
             filter() {
                 const root = document.getElementById('erp-sidebar');
                 const term = this.q.trim().toLowerCase();
                 const items = root.querySelectorAll('[data-menu-label]');
                 let visible = 0;

                 items.forEach((item) => {
                     const hit = term === '' || item.dataset.menuLabel.toLowerCase().includes(term);
                     item.style.display = hit ? '' : 'none';
                     if (hit) visible += 1;
                 });

                 root.querySelectorAll('[data-menu-group]').forEach((group) => {
                     const anyVisible = Array.from(group.querySelectorAll('[data-menu-label]'))
                         .some((item) => item.style.display !== 'none');
                     group.style.display = term === '' || anyVisible ? '' : 'none';
                 });

                 this.noMatch = term !== '' && visible === 0;
             },
             clear() {
                 this.q = '';
                 this.filter();
             },
         }"
         @keydown.window="
             if ($event.key === '/' && ! $event.metaKey && ! $event.ctrlKey && ! $event.altKey && ! ['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
                 $event.preventDefault();
                 $refs.menuSearch.focus();
             }
         "
         @keydown.escape.window="if (document.activeElement === $refs.menuSearch) { clear(); }">

        {{-- Filter box: `/` jumps here from anywhere, Escape clears it. --}}
        <div class="relative mt-3 px-1">
            <input x-ref="menuSearch" type="search" x-model="q" @input="filter()"
                   placeholder="Search menus…  press / to focus"
                   aria-label="Search menus"
                   class="field w-full !pl-9 text-sm">
            <x-icon name="search" :size="15"
                    class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-surface-soft" />
            <button type="button" x-show="q !== ''" x-cloak @click="clear()"
                    aria-label="Clear menu search"
                    class="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink">
                <x-icon name="close" :size="14" />
            </button>
        </div>

        <p x-show="noMatch" x-cloak class="px-3 pb-1 pt-2 text-xs text-surface-soft">
            No menu matches '<span x-text="q"></span>'
        </p>

        @if (auth()->user()?->hasRole('super-admin'))
            @php
                $navCompanies = \Illuminate\Support\Facades\Cache::remember(
                    'erp.nav.companies',
                    now()->addMinutes(5),
                    static fn () => \App\Models\Company::query()->orderBy('name')->get(['id', 'code', 'name'])
                );
                $companiesMenuOpen = request()->routeIs('superadmin.studio.*', 'superadmin.show', 'superadmin.templates.*', 'superadmin.users.*');
            @endphp
            <div data-menu-group x-data="{ companiesOpen: {{ $companiesMenuOpen ? 'true' : 'false' }} }">
                <div class="nav-group-label sidebar-label">Platform Control</div>
                <div class="space-y-0.5">
                    <button type="button"
                            @click="companiesOpen = ! companiesOpen"
                            :aria-expanded="companiesOpen.toString()"
                            data-menu-label="Companies"
                            @class(['nav-item w-full justify-between', 'is-active' => $companiesMenuOpen])>
                        <span class="flex min-w-0 items-center gap-3">
                            <x-icon name="building" :size="18" />
                            <span class="sidebar-label truncate">Companies</span>
                        </span>
                        <x-icon name="chevron-down" :size="15"
                                class="sidebar-label shrink-0 transition-transform duration-150"
                                x-bind:class="companiesOpen ? 'rotate-180' : ''" />
                    </button>

                    <div x-show="companiesOpen" x-cloak x-transition class="space-y-0.5 pl-4">
                        @foreach ($navCompanies as $navCompany)
                            @php
                                $isCompanyActive = request()->routeIs('superadmin.studio.*', 'superadmin.show', 'superadmin.templates.*', 'superadmin.users.*')
                                    && (int) optional(request()->route('company'))->id === $navCompany->id;
                            @endphp
                            <a href="{{ route('superadmin.studio.show', $navCompany) }}"
                               title="{{ $navCompany->name }} ({{ $navCompany->code }})"
                               data-menu-label="{{ $navCompany->name }} {{ $navCompany->code }}"
                               @class(['nav-item text-[13px]', 'is-active' => $isCompanyActive])
                               @if ($isCompanyActive) aria-current="page" @endif>
                                <x-icon name="sliders" :size="15" />
                                <span class="sidebar-label truncate">{{ $navCompany->name }}</span>
                            </a>
                        @endforeach
                    </div>

                    <a href="{{ route('superadmin.index') }}"
                       title="All Companies"
                       data-menu-label="All Companies"
                       @class(['nav-item', 'is-active' => request()->routeIs('superadmin.index')])
                       @if (request()->routeIs('superadmin.index')) aria-current="page" @endif>
                        <x-icon name="grid" :size="18" />
                        <span class="sidebar-label truncate">All Companies</span>
                    </a>

                    <a href="{{ route('superadmin.activity') }}"
                       title="Activity Log"
                       data-menu-label="Activity Log"
                       @class(['nav-item', 'is-active' => request()->routeIs('superadmin.activity')])
                       @if (request()->routeIs('superadmin.activity')) aria-current="page" @endif>
                        <x-icon name="history" :size="18" />
                        <span class="sidebar-label truncate">Activity Log</span>
                    </a>

                    <a href="{{ route('superadmin.system-status') }}"
                       title="System Status"
                       data-menu-label="System Status"
                       @class(['nav-item', 'is-active' => request()->routeIs('superadmin.system-status')])
                       @if (request()->routeIs('superadmin.system-status')) aria-current="page" @endif>
                        <x-icon name="check" :size="18" />
                        <span class="sidebar-label truncate">System Status</span>
                    </a>
                </div>
            </div>
        @endif

        @foreach ($liveGroups as $group)
            <div data-menu-group>
                <div class="nav-group-label sidebar-label">{{ $group['label'] }}</div>

                <div class="space-y-0.5">
                    @foreach ($group['items'] as $item)
                        @php
                            $isActive = request()->routeIs($item['active'] ?? $item['route']);
                        @endphp

                        <a href="{{ route($item['route']) }}"
                           title="{{ $item['label'] }}"
                           data-menu-label="{{ $item['label'] }}"
                           @class(['nav-item', 'is-active' => $isActive])
                           @if ($isActive) aria-current="page" @endif>
                            <x-icon :name="$item['icon'] ?? 'grid'" :size="18" />
                            <span class="sidebar-label truncate">{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

        @foreach ($customMenuGroups as $customGroupLabel => $customItems)
            <div data-menu-group>
                <div class="nav-group-label sidebar-label">{{ $customGroupLabel }}</div>
                <div class="space-y-0.5">
                    @foreach ($customItems as $customItem)
                        <a href="{{ $customItem['target_url'] }}"
                           title="{{ $customItem['label'] }}"
                           data-menu-label="{{ $customItem['label'] }}"
                           class="nav-item">
                            <x-icon :name="$customItem['icon'] ?? 'grid'" :size="18" />
                            <span class="sidebar-label truncate">{{ $customItem['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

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

    @if (request()->routeIs('superadmin.*'))
        <div class="px-3 pb-3">
            <a href="{{ route('superadmin.activity') }}"
               class="sa-sidebar-lime block p-3 transition hover:brightness-95">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold">Platform Control</span>
                    <span class="rounded-full bg-slate-950 px-2 py-0.5 text-[10px] font-bold text-white">Live</span>
                </div>
                <p class="mt-1 text-[11px] opacity-80">Audit trail, studio &amp; tenant locks active</p>
            </a>
        </div>
    @endif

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
