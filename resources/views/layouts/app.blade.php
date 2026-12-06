<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">

    {{-- Apply stored theme and sidebar state before paint so there is no flash or jump. --}}
    <script>
        (() => {
            const stored = localStorage.getItem('erp-theme');
            const dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';

            if (localStorage.getItem('erp-sidebar') === 'collapsed') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="font-sans">
<div x-data class="min-h-screen">

    @include('layouts.sidebar')

    <div id="erp-main" class="flex min-h-screen min-w-0 flex-1 flex-col transition-[padding] duration-200 ease-out lg:pl-64">

        {{-- Top bar --}}
        <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-surface-line bg-surface-card/85 px-4 backdrop-blur lg:px-6">

            <button type="button"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-surface-line/80 bg-surface-card text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                    @click="window.innerWidth >= 1024 ? $store.sidebar.toggleDesktop() : $store.sidebar.toggleMobile()"
                    :title="$store.sidebar.collapsed ? 'Expand menu' : 'Collapse menu'"
                    aria-label="Toggle navigation menu"
                    :aria-expanded="(! $store.sidebar.collapsed).toString()">
                <x-icon name="menu" :size="19" />
            </button>

            {{-- Global search (module-aware search lands with Phase 2) --}}
            <label class="relative hidden max-w-md flex-1 sm:block">
                <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-surface-soft">
                    <x-icon name="search" :size="16" />
                </span>
                <input type="search" placeholder="Search products, orders, documents…"
                       class="field ps-9 pe-3 py-2" aria-label="Global search">
            </label>

            <div class="ms-auto flex items-center gap-1.5">
                {{-- Theme toggle --}}
                <button type="button" class="rounded-lg p-2 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                        @click="$store.theme.toggle()"
                        :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                        aria-label="Toggle colour theme">
                    <span x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="18" /></span>
                    <span x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="18" /></span>
                </button>

                {{-- Notifications --}}
                <a href="#" class="relative rounded-lg p-2 text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink"
                   aria-label="Notifications">
                    <x-icon name="bell" :size="18" />
                    <span class="absolute right-1.5 top-1.5 h-2 w-2 rounded-full bg-rose-500 ring-2 ring-surface-card"></span>
                </a>

                {{-- Account --}}
                <x-dropdown align="right" width="64">
                    <x-slot name="trigger">
                        <button class="flex items-center gap-2 rounded-lg py-1.5 ps-1.5 pe-2 transition hover:bg-surface-muted">
                            <span class="grid h-8 w-8 place-items-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 text-xs font-bold text-white">
                                {{ strtoupper(substr(auth()->user()->name ?? '?', 0, 1)) }}
                            </span>
                            <span class="hidden text-left leading-tight sm:block">
                                <span class="block text-sm font-semibold text-surface-ink">{{ auth()->user()->name }}</span>
                                <span class="block text-[11px] text-surface-soft">{{ optional(auth()->user()->getRoleNames())->first() ?: 'No role' }}</span>
                            </span>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profile.edit')">
                            <x-icon name="user" :size="15" class="me-2" /> {{ __('Profile') }}
                        </x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link href="{{ route('logout') }}" onclick="event.preventDefault(); this.closest('form').submit();">
                                <x-icon name="logout" :size="15" class="me-2" /> {{ __('Log Out') }}
                            </x-dropdown-link>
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

        {{-- Optional page header (backwards compatible with Breeze's $header slot) --}}
        @isset($header)
            <div class="border-b border-surface-line bg-surface-card">
                <div class="px-4 py-5 lg:px-6">
                    {{ $header }}
                </div>
            </div>
        @endisset

        <main class="erp-page animate-fade-up">
            {{ $slot }}
        </main>

        <footer class="mt-auto border-t border-surface-line px-5 py-4 text-xs text-surface-soft">
            © {{ date('Y') }} {{ config('app.name') }} — operational textile ERP (Accounts & Finance out of scope)
        </footer>
    </div>
</div>

<x-form-modal />
</body>
</html>
