{{-- Mobile scrim --}}
<div class="fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-sm lg:hidden"
     x-show="sidebarOpen" x-transition.opacity
     @click="sidebarOpen = false" x-cloak></div>

<aside
    class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-surface-line bg-surface-card transition-transform duration-200 lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">

    {{-- Brand --}}
    <div class="flex h-16 shrink-0 items-center gap-3 border-b border-surface-line px-5">
        <span class="grid h-9 w-9 place-items-center rounded-lg bg-gradient-to-br from-brand-500 to-brand-700 text-sm font-black text-white shadow-md shadow-brand-500/30">T</span>
        <div class="min-w-0 leading-tight">
            <div class="truncate text-sm font-bold text-surface-ink">{{ config('app.name') }}</div>
            <div class="text-[11px] font-medium uppercase tracking-widest text-surface-soft">Textile ERP</div>
        </div>
        <button class="ms-auto rounded-md p-1 text-surface-soft hover:text-surface-ink lg:hidden"
                @click="sidebarOpen = false" aria-label="Close menu">
            <x-icon name="menu" />
        </button>
    </div>

    {{-- Navigation (already permission-filtered by AppLayout::navGroups()) --}}
    <nav class="flex-1 overflow-y-auto px-3 pb-6" aria-label="Main">
        @foreach ($navGroups as $group)
            <div class="nav-group-label">{{ $group['label'] }}</div>

            @foreach ($group['items'] as $item)
                @if ($item['route'])
                    @php($isActive = request()->routeIs($item['active'] ?? $item['route']))

                    <a href="{{ route($item['route']) }}"
                       @class(['nav-item', 'is-active' => $isActive])
                       @if ($isActive) aria-current="page" @endif>
                        <x-icon :name="$item['icon'] ?? 'grid'" />
                        <span>{{ $item['label'] }}</span>
                    </a>
                @else
                    {{-- Not built yet: disabled roadmap entry, never a dead link. --}}
                    <span class="nav-item is-disabled" title="Planned for {{ $item['phase'] ?? 'a later phase' }}">
                        <x-icon :name="$item['icon'] ?? 'grid'" />
                        <span>{{ $item['label'] }}</span>
                        <span class="ms-auto rounded bg-surface-muted px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-surface-soft">
                            {{ $item['phase'] ?? 'soon' }}
                        </span>
                    </span>
                @endif
            @endforeach
        @endforeach
    </nav>

    {{-- Footer --}}
    <div class="border-t border-surface-line px-5 py-3">
        <p class="text-[11px] leading-relaxed text-surface-soft">
            {{ config('app.name') }} · v0.1<br>
            Laravel 12 · Phase 2
        </p>
    </div>
</aside>
