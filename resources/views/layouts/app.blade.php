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
@php
    // Phase 29 — one resolved presentation bundle for this request (safe
    // defaults when the company has no theme row, so unthemed installs
    // render exactly as before).
    $uiTheme = erp_theme();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $uiTheme['exists'] ? (string) $uiTheme['locale'] : app()->getLocale()) }}"
      data-design-style="{{ $uiTheme['exists'] ? ($uiTheme['design_style'] ?? 'default') : 'default' }}"
      @if ($uiTheme['exists'] && $uiTheme['density'] === 'compact') data-density="compact" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="erp-auth-user" content="{{ auth()->id() }}">
    <meta name="erp-bind-tab-user" content="{{ session('erp_bind_tab_user', '') }}">
    <meta name="erp-clear-tab-user" content="{{ session('erp_clear_tab_user') ? '1' : '0' }}">

    <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>

    {{-- Apply stored theme and sidebar state before paint so there is no flash or jump.
         Phase 29: when the company set a server-side default (default_theme),
         it wins over the OS preference but the user's own toggle (localStorage)
         still wins for that session. --}}
    <script>
        (() => {
            const serverDefault = @json($uiTheme['exists'] ? $uiTheme['default_theme'] : null);
            window.__ERP_DEFAULT_THEME = serverDefault;

            const stored = localStorage.getItem('erp-theme');
            const dark = stored ? stored === 'dark'
                : serverDefault === 'dark' ? true
                : serverDefault === 'light' ? false
                : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';

            const storedSidebar = localStorage.getItem('erp-sidebar');
            window.__ERP_SIDEBAR_DEFAULT = @json($uiTheme['exists'] && $uiTheme['sidebar_collapsed_default']);
            if (storedSidebar === 'collapsed' || (storedSidebar !== 'expanded' && window.__ERP_SIDEBAR_DEFAULT)) {
                document.documentElement.classList.add('sidebar-collapsed');
            }

            const storedMotion = localStorage.getItem('erp-motion');
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (storedMotion === 'off' || (! storedMotion && reduceMotion)) {
                document.documentElement.classList.add('no-motion');
            }

            const clearTab = @json((bool) session('erp_clear_tab_user'));
            const bindUser = @json((string) session('erp_bind_tab_user', ''));
            const serverUser = @json((string) (auth()->id() ?? ''));

            if (clearTab) {
                sessionStorage.removeItem('erp-tab-user');
            }
            if (bindUser) {
                sessionStorage.setItem('erp-tab-user', bindUser);
            } else if (serverUser) {
                const storedTabUser = sessionStorage.getItem('erp-tab-user');
                const urlParams = new URLSearchParams(window.location.search);
                if (! storedTabUser) {
                    sessionStorage.setItem('erp-tab-user', serverUser);
                } else if (storedTabUser !== serverUser && ! urlParams.has('_eu')) {
                    urlParams.set('_eu', storedTabUser);
                    window.location.replace(window.location.pathname + '?' + urlParams.toString() + window.location.hash);
                }
            }
        })();
    </script>

    @php
        $isSuperAdminUi = request()->routeIs('superadmin.*');
        $viteEntries = ['resources/css/app.css', 'resources/js/app.js'];
        if ($isSuperAdminUi) {
            $viteEntries[] = 'resources/css/superadmin.css';
        }
        if ($uiTheme['exists']) {
            $themeStyleKey = in_array($uiTheme['design_style'] ?? 'default', \App\Models\SuperAdmin\XUiTheme::DESIGN_STYLES, true)
                ? $uiTheme['design_style']
                : 'default';
            $viteEntries[] = "resources/css/themes/{$themeStyleKey}.css";
            $viteEntries[] = "resources/js/themes/{$themeStyleKey}.js";
        }
    @endphp
    @include('partials.protection-config')
    @vite($viteEntries)

    @php
        $studioBranding = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)->forCompany(
            app(\App\Support\CurrentCompany::class)->id()
        )['branding'] ?? [];
    @endphp
    @if (! empty($studioBranding['primary_color']) || ! empty($studioBranding['accent_color']))
        <style>
            :root {
                @if (! empty($studioBranding['primary_color']))
                --studio-primary: {{ $studioBranding['primary_color'] }};
                @endif
                @if (! empty($studioBranding['accent_color']))
                --studio-accent: {{ $studioBranding['accent_color'] }};
                @endif
            }
        </style>
    @endif

    {{-- Phase 29 — company theme block: CSS custom properties only, so one
         `npm run build` serves every theme (§11.6). Tailwind tokens stay
         authoritative; presets merely remap variables consumed by the rules
         in app.css. Emitted only when a theme row exists (no row = today's
         markup). The font string comes from config/superadmin.php (server
         controlled), never from user input. --}}
    @if ($uiTheme['exists'])
        {{-- The font string comes from config/superadmin.php (server
             controlled, never user input), hence the raw echo. --}}
        <style>
            :root {
                --brand-primary: {{ erp_brand_primary() }};
                --brand-accent: {{ erp_brand_accent() }};
                @if ($brandGradient = erp_brand_gradient())
                --brand-gradient: {{ $brandGradient }};
                @endif
                --font-ui: {!! config("superadmin.ui_theme_presets.{$uiTheme['theme_preset']}.font") ?: "'Inter', ui-sans-serif, system-ui, sans-serif" !!};
                --density-row: {{ $uiTheme['density'] === 'compact' ? '0.375rem' : '0.75rem' }};
                --swal2-confirm-button-background-color: var(--brand-primary);
            }
        </style>
    @endif
</head>
<body class="font-sans" @if ($isSuperAdminUi) data-superadmin-ui="true" @endif>
<x-preloader />
<a href="#erp-main-content"
   class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-brand-600 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white focus:shadow-pop">
    Skip to main content
</a>
<div x-data class="min-h-screen">

    @include('layouts.sidebar')

    <div id="erp-main" class="flex min-h-screen min-w-0 flex-1 flex-col transition-[padding] duration-200 ease-out lg:pl-64">

        {{-- Top bar --}}
        <header id="erp-topbar" class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-surface-line bg-surface-card/85 px-4 backdrop-blur lg:px-6">

            <button type="button"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-surface-line/80 bg-surface-card text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                    @click="window.innerWidth >= 1024 ? $store.sidebar.toggleDesktop() : $store.sidebar.toggleMobile()"
                    :title="$store.sidebar.collapsed ? 'Expand menu' : 'Collapse menu'"
                    aria-label="Toggle navigation menu"
                    :aria-expanded="(! $store.sidebar.collapsed).toString()">
                <x-icon name="menu" :size="19" />
            </button>

            {{-- Global search (Ctrl+K / Cmd+K command palette + full search) --}}
            <div class="relative hidden max-w-md flex-1 sm:block"
                 x-data="{
                     q: '',
                     open: false,
                     loading: false,
                     results: [],
                     timer: null,
                     fetchResults() {
                         clearTimeout(this.timer);
                         const term = this.q.trim();
                         if (term.length < 2) { this.results = []; this.open = false; return; }
                         this.timer = setTimeout(async () => {
                             this.loading = true;
                             try {
                                 const res = await fetch(`{{ route('search') }}?json=1&q=${encodeURIComponent(term)}`, {
                                     headers: { 'Accept': 'application/json' }
                                 });
                                 const data = await res.json();
                                 this.results = data.results || [];
                                 this.open = true;
                             } catch (e) { this.results = []; }
                             this.loading = false;
                         }, 180);
                     }
                 }"
                 @keydown.window.prevent.ctrl.k="$refs.globalSearch.focus(); $refs.globalSearch.select()"
                 @keydown.window.prevent.meta.k="$refs.globalSearch.focus(); $refs.globalSearch.select()"
                 @click.outside="open = false"
                 @keydown.escape.window="open = false">
                <form action="{{ route('search') }}" method="GET" class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-surface-soft">
                        <x-icon name="search" :size="16" />
                    </span>
                    <input x-ref="globalSearch" x-model="q" @input="fetchResults()" @focus="if (results.length) open = true"
                           type="search" name="q" placeholder="Search products, orders, documents… (Ctrl+K)"
                           class="field ps-9 pe-14 py-2" aria-label="Global search" autocomplete="off">
                    <kbd class="pointer-events-none absolute inset-y-0 right-2.5 my-auto hidden h-5 items-center rounded border border-surface-line bg-surface-muted px-1.5 text-[10px] font-medium text-surface-soft lg:inline-flex">Ctrl+K</kbd>
                </form>

                <div x-show="open" x-cloak
                     class="absolute left-0 right-0 top-full z-50 mt-1.5 max-h-80 overflow-y-auto rounded-xl border border-surface-line bg-surface-card p-1.5 shadow-lg">
                    <template x-if="loading">
                        <div class="px-3 py-2 text-xs text-surface-soft">Searching…</div>
                    </template>
                    <template x-if="!loading && results.length === 0">
                        <div class="px-3 py-2 text-xs text-surface-soft">No matching records.</div>
                    </template>
                    <template x-for="item in results" :key="item.url + item.title">
                        <a :href="item.url"
                           class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm transition hover:bg-surface-muted">
                            <div class="min-w-0">
                                <div class="truncate font-medium text-surface-ink" x-text="item.title"></div>
                                <div class="truncate text-xs text-surface-soft" x-text="item.subtitle"></div>
                            </div>
                            <span class="shrink-0 rounded bg-surface-muted px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-surface-soft" x-text="item.type"></span>
                        </a>
                    </template>
                    <a :href="`{{ route('search') }}?q=${encodeURIComponent(q)}`"
                       class="mt-1 block border-t border-surface-line px-3 py-1.5 text-center text-xs font-medium text-brand-600 hover:underline">
                        View all results
                    </a>
                </div>
            </div>

            <div class="ms-auto flex items-center gap-1.5">
                {{-- Fun effects / animations toggle --}}
                <button type="button"
                        class="btn-icon rounded-lg p-2 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                        :class="$store.motion.enabled ? 'text-brand-600 dark:text-brand-400' : 'opacity-60'"
                        @click="$store.motion.toggle()"
                        :title="$store.motion.enabled ? 'Turn fun effects off' : 'Turn fun effects on'"
                        aria-label="Toggle fun effects"
                        :aria-pressed="$store.motion.enabled.toString()">
                    <x-icon name="sparkles" :size="18" />
                </button>

                {{-- Theme toggle --}}
                <button type="button" class="rounded-lg p-2 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                        @click="$store.theme.toggle()"
                        :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                        aria-label="Toggle colour theme">
                    <span x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="18" /></span>
                    <span x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="18" /></span>
                </button>

                {{-- Notifications Modal Trigger --}}
                @php
                    $activeCompanyIdForNotifs = app(\App\Support\CurrentCompany::class)->id();
                    $unreadNotificationsCount = ($activeCompanyIdForNotifs !== null && auth()->check())
                        ? \App\Models\ErpNotification::query()
                            ->forCompany($activeCompanyIdForNotifs)
                            ->where('user_id', auth()->id())
                            ->whereNull('read_at')
                            ->count()
                        : 0;
                @endphp
                <div x-data="erpNotificationCenter({
                        initialUnread: {{ $unreadNotificationsCount }},
                        indexUrl: '{{ route('notifications.index') }}',
                        readAllUrl: '{{ route('notifications.read_all') }}',
                        readUrlTemplate: '{{ url('/notifications/__ID__/read') }}'
                     })"
                     @open-notifications-modal.window="openModal()"
                     @keydown.escape.window="closeModal()"
                     class="relative">
                    <button type="button"
                            @click="toggleModal()"
                            class="relative rounded-lg p-2 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                            aria-label="Notifications"
                            :aria-expanded="open">
                        <x-icon name="bell" :size="18" />
                        <span x-show="unreadCount > 0"
                              x-cloak
                              class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-rose-500 ring-2 ring-surface-card"></span>
                    </button>

                    {{-- Notification Center Modal --}}
                    <template x-teleport="body">
                        <div x-show="open"
                             x-cloak
                             class="fixed inset-0 z-50 flex items-start justify-center bg-slate-950/50 p-4 pt-16 backdrop-blur-xs"
                             @click.self="closeModal()">
                            <div class="w-full max-w-lg overflow-hidden rounded-2xl border border-surface-line bg-surface-card shadow-2xl"
                                 role="dialog"
                                 aria-modal="true"
                                 aria-label="Notifications">
                                <div class="flex items-center justify-between border-b border-surface-line px-5 py-3.5">
                                    <div class="flex items-center gap-2">
                                        <h2 class="text-sm font-bold text-surface-ink">Notifications</h2>
                                        <span x-show="unreadCount > 0"
                                              x-text="unreadCount + ' unread'"
                                              class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-semibold text-amber-600 dark:text-amber-400"></span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button"
                                                @click="markAllRead()"
                                                x-show="unreadCount > 0"
                                                class="btn-secondary py-1 text-xs">
                                            Mark all read
                                        </button>
                                        <button type="button"
                                                @click="closeModal()"
                                                class="rounded-lg p-1 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                                                aria-label="Close notifications">
                                            <x-icon name="x" :size="16" />
                                        </button>
                                    </div>
                                </div>

                                <div class="border-b border-surface-line px-5 py-2.5">
                                    <input type="search"
                                           x-model="search"
                                           @input.debounce.250ms="load()"
                                           placeholder="Search notifications…"
                                           aria-label="Search notifications"
                                           class="w-full rounded-lg border border-surface-line bg-surface-muted/50 px-3 py-1.5 text-xs text-surface-ink placeholder:text-surface-soft focus:border-brand-500 focus:outline-none" />
                                </div>

                                <div class="max-h-[60vh] overflow-y-auto divide-y divide-surface-line">
                                    <template x-if="loading">
                                        <div class="px-5 py-8 text-center text-xs text-surface-soft">Loading notifications…</div>
                                    </template>

                                    <template x-if="!loading && items.length === 0">
                                        <div class="px-5 py-10 text-center">
                                            <p class="text-sm font-semibold text-surface-ink">No notifications</p>
                                            <p class="mt-1 text-xs text-surface-soft">You are all caught up.</p>
                                        </div>
                                    </template>

                                    <template x-for="item in items" :key="item.id">
                                        <div class="flex items-start justify-between gap-3 px-5 py-3.5 transition hover:bg-surface-muted/40">
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-2">
                                                    <span :class="item.is_read ? 'pill pill-neutral' : 'pill pill-warning'"
                                                          x-text="item.is_read ? 'Read' : 'Unread'"></span>
                                                    <span class="truncate text-sm font-semibold text-surface-ink" x-text="item.title"></span>
                                                </div>
                                                <p x-show="item.body" class="mt-1 text-xs text-surface-soft" x-text="item.body"></p>
                                                <p class="mt-1 text-[11px] text-surface-soft" x-text="item.created_at"></p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-1.5">
                                                <a x-show="item.action_url"
                                                   :href="item.action_url"
                                                   @click="closeModal()"
                                                   class="btn-secondary py-1 text-xs">Open</a>
                                                <button type="button"
                                                        x-show="!item.is_read"
                                                        @click="markRead(item)"
                                                        class="btn-primary py-1 text-xs">Mark read</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Account --}}
                <x-dropdown align="right" width="64">
                    <x-slot name="trigger">
                        <button class="flex items-center gap-2 rounded-lg py-1.5 ps-1.5 pe-2 transition hover:bg-surface-muted">
                            @if (auth()->user()?->hasRole('super-admin'))
                                <img src="{{ asset('assets/superadmin-avatar.png') }}"
                                     alt="{{ auth()->user()->name }}"
                                     width="32"
                                     height="32"
                                     class="h-8 w-8 shrink-0 rounded-full object-cover shadow-sm" />
                            @else
                                <span class="grid h-8 w-8 place-items-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 text-xs font-bold text-white">
                                    {{ strtoupper(substr(auth()->user()->name ?? '?', 0, 1)) }}
                                </span>
                            @endif
                            <span class="hidden text-left leading-tight sm:block">
                                <span class="block text-sm font-semibold text-surface-ink">{{ auth()->user()->name }}</span>
                                <span class="block text-[11px] text-surface-soft">{{ optional(auth()->user()->getRoleNames())->first() ?: 'No role' }}</span>
                            </span>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        @if (auth()->user()?->hasRole('super-admin'))
                            <x-dropdown-link :href="route('profile.sessions.index')">
                                <x-icon name="sliders" :size="15" class="me-2" /> Session &amp; Login Settings
                            </x-dropdown-link>
                        @endif
                        <x-dropdown-link :href="route('profile.edit')">
                            <x-icon name="user" :size="15" class="me-2" /> {{ __('Profile') }}
                        </x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}" id="erp-logout-form">
                            @csrf
                            @if (auth()->user()?->hasRole('super-admin'))
                                <input type="hidden" name="redirect_to" id="erp-logout-redirect" value="login">
                                <x-dropdown-link href="{{ route('logout') }}"
                                    data-prompt-title="Where would you like to go?"
                                    data-confirm-label="Super-Admin Login"
                                    data-deny-label="Admin / Company Login"
                                    onclick="event.preventDefault(); window.erpSuperAdminLogoutPrompt ? window.erpSuperAdminLogoutPrompt('erp-logout-form', 'erp-logout-redirect', this) : document.getElementById('erp-logout-form').submit();">
                                    <x-icon name="logout" :size="15" class="me-2" /> {{ __('Log Out') }}
                                </x-dropdown-link>
                            @else
                                <x-dropdown-link href="{{ route('logout') }}" onclick="event.preventDefault(); this.closest('form').submit();">
                                    <x-icon name="logout" :size="15" class="me-2" /> {{ __('Log Out') }}
                                </x-dropdown-link>
                            @endif
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>
        </header>

        {{-- Flash messages are handed to app.js as JSON, not rendered as HTML:
             session messages embed user-derived text (names, codes) that must
             never be parsed as markup. app.js turns each entry into a toast. --}}
        @php
            $flash = [];
            foreach (['success', 'error', 'info', 'warning'] as $flashType) {
                if (session()->has($flashType)) {
                    $flash[$flashType] = (string) session($flashType);
                }
            }
            if (session()->has('celebrate')) {
                $flash['celebrate'] = (bool) session('celebrate');
            }
        @endphp

        @if ($flash !== [])
            <script type="application/json" id="erp-flash">{!! json_encode($flash, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>

            {{-- No-JS fallback: same messages, no toast. --}}
            <noscript>
                <div class="space-y-3 px-4 pt-4 lg:px-6">
                    @foreach ($flash as $flashType => $flashMessage)
                        <div class="erp-card flex items-start gap-3 border-s-4 p-4
                            {{ ['success' => 'border-s-emerald-500', 'error' => 'border-s-rose-500', 'warning' => 'border-s-amber-500', 'info' => 'border-s-sky-500'][$flashType] ?? 'border-s-sky-500' }}">
                            <span class="mt-0.5"><span class="{{ ['success' => 'pill-success', 'error' => 'pill-danger', 'info' => 'pill-info', 'warning' => 'pill-warning'][$flashType] ?? 'pill-info' }}">{{ ucfirst($flashType) }}</span></span>
                            <p class="text-sm text-surface-ink">{{ $flashMessage }}</p>
                        </div>
                    @endforeach
                </div>
            </noscript>
        @endif

        {{-- Phase 27.2 — permanent "Login As" reminder: always the first thing
             on screen while a Super-Admin is visiting a company login. Read
             from the session helper (not a shared view variable) so it can
             never outlive the visit. --}}
        @if (($impersonation = impersonationContext()) !== null)
            <div class="mx-4 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-300/70 bg-sky-50/80 px-4 py-2.5 text-xs text-sky-900 dark:border-sky-700/60 dark:bg-sky-950/40 dark:text-sky-100 lg:mx-6">
                <p>
                    <strong>Login As view:</strong>
                    You are logged in as <strong>{{ $impersonation['target_name'] }}</strong>
                    ({{ $impersonation['role'] }}) of <strong>{{ $impersonation['company_name'] }}</strong>
                    — this is a Super-Admin view. Everything you do here is recorded against your own name.
                </p>
                <form method="POST" action="{{ route('impersonation.leave') }}"
                      data-confirm="Return to your own Super-Admin session?">
                    @csrf
                    <input type="hidden" name="reason" value="Returned to the Super-Admin console">
                    <button type="submit" class="btn-secondary whitespace-nowrap">Leave and return to the console</button>
                </form>
            </div>
        @endif

        @if (! crudEnabled())
            <div class="mx-4 mt-4 rounded-xl border border-amber-300/70 bg-amber-50/80 px-4 py-2.5 text-xs text-amber-900 dark:border-amber-700/50 dark:bg-amber-950/30 dark:text-amber-200 lg:mx-6">
                <strong>Display-only mode:</strong> Create, edit, and delete actions are turned off for this company. You can still view records, run reports, print slips, and export CSV/PDFs.
            </div>
        @endif

        {{-- Optional page header (backwards compatible with Breeze's $header slot) --}}
        <div id="erp-page-header">
            @isset($header)
                <div class="border-b border-surface-line bg-surface-card">
                    <div class="px-4 py-5 lg:px-6">
                        {{ $header }}
                    </div>
                </div>
            @endisset
        </div>

        <main id="erp-main-content" tabindex="-1" class="erp-page animate-fade-up">
            {{ $slot }}
        </main>

        <footer class="mt-auto border-t border-surface-line px-5 py-4 text-xs text-surface-soft">
            @php
                $studioFooter = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)->forCompany(
                    app(\App\Support\CurrentCompany::class)->id()
                )['branding']['footer_text'] ?? null;
            @endphp
            @if (! empty($studioFooter))
                {{ $studioFooter }}
            @else
                © {{ date('Y') }} {{ config('app.name') }} — operational textile ERP (Accounts & Finance out of scope)
            @endif
        </footer>
    </div>
</div>

<x-form-modal />
</body>
</html>
