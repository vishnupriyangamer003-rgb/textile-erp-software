<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Developer Super-Admin · {{ config('app.name') }}</title>

    <script>
        (() => {
            const stored = localStorage.getItem('erp-theme');
            const dark = stored ? stored === 'dark' : true;
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/css/superadmin.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#e7e9e4] font-sans text-slate-900 antialiased transition-colors duration-200 selection:bg-cyan-500/30 dark:bg-slate-950 dark:text-slate-100">
<div x-data class="relative flex min-h-screen flex-col justify-between overflow-x-hidden px-5 py-6 sm:px-8 sm:py-8">

    {{-- Full-bleed blurred atmospheric backdrop (cardless layout) --}}
    <img src="{{ asset('assets/svg/jacquard-pattern.svg') }}"
         alt=""
         class="pointer-events-none fixed inset-0 h-full w-full scale-105 object-cover opacity-[0.12] blur-[3px] dark:opacity-[0.16] dark:invert"
         aria-hidden="true" />
    <div class="pointer-events-none fixed inset-0 opacity-45 blur-2xl"
         style="background-image: radial-gradient(circle at 22% 24%, rgba(34,211,238,0.28), transparent 46%), radial-gradient(circle at 78% 72%, rgba(233,249,107,0.24), transparent 48%), radial-gradient(circle at 50% 48%, rgba(99,102,241,0.22), transparent 55%);"
         aria-hidden="true"></div>
    <div class="pointer-events-none fixed inset-0 bg-gradient-to-b from-white/35 via-transparent to-white/45 dark:from-slate-950/60 dark:via-slate-950/35 dark:to-slate-950/80"
         aria-hidden="true"></div>

    {{-- Minimal Top Bar --}}
    <header class="relative z-30 mx-auto flex w-full max-w-6xl items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <img src="{{ asset('assets/developer-logo.png') }}"
                 alt="Developer Logo"
                 width="38"
                 height="38"
                 class="h-9 w-9 shrink-0 rounded-xl border border-amber-400/40 bg-[#121212] object-cover shadow-md" />
            <div class="leading-tight">
                <span class="block text-xs font-bold uppercase tracking-[0.18em] text-slate-700 dark:text-[#e9f96b]">Platform Core</span>
                <span class="block text-sm font-bold text-slate-900 dark:text-white">{{ config('app.name') }}</span>
            </div>
        </div>

        <div class="flex items-center gap-2.5">
            <a href="{{ route('login') }}"
               class="rounded-full border border-slate-300/80 bg-white/60 px-3.5 py-1.5 text-xs font-semibold text-slate-700 backdrop-blur-md transition hover:bg-white dark:border-white/15 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/20">
                ← Mill Login
            </a>

            <button type="button"
                    class="relative z-30 inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border border-slate-300/80 bg-white/60 text-slate-700 backdrop-blur-md transition hover:bg-white dark:border-white/15 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/20"
                    @click="$store.theme.toggle()"
                    :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                    aria-label="Toggle colour theme">
                <span class="pointer-events-none" x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="17" /></span>
                <span class="pointer-events-none" x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="17" /></span>
            </button>
        </div>
    </header>

    {{-- Centered Cardless Hero + Translucent Pill Form --}}
    <main class="relative z-20 mx-auto my-auto flex w-full max-w-md flex-col items-center py-6 text-center">

        {{-- Interactive 3D Developer Control-Plane SVG (no box/card wrapper) --}}
        <div class="sa-3d-stage w-full max-w-[230px]"
             x-data="{
                 rx: 0,
                 ry: 0,
                 reducedMotion() {
                     return document.documentElement.classList.contains('no-motion')
                         || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                 },
                 onMove(e) {
                     if (this.reducedMotion()) return;
                     const rect = $el.getBoundingClientRect();
                     const px = (e.clientX - rect.left) / rect.width - 0.5;
                     const py = (e.clientY - rect.top) / rect.height - 0.5;
                     this.rx = (-py * 12).toFixed(2);
                     this.ry = (px * 14).toFixed(2);
                 },
                 onLeave() {
                     this.rx = 0;
                     this.ry = 0;
                 }
             }"
             @mousemove="onMove($event)"
             @mouseleave="onLeave()">
            <div class="sa-3d-card transition-transform duration-200 ease-out"
                 :style="`transform: rotateX(${rx}deg) rotateY(${ry}deg)`">
                <svg viewBox="0 0 280 200" fill="none" xmlns="http://www.w3.org/2000/svg"
                     class="h-auto w-full drop-shadow-[0_18px_32px_rgba(0,0,0,0.35)]" aria-hidden="true">
                    <defs>
                        <linearGradient id="saCubeTop" x1="90" y1="44" x2="190" y2="108" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#334155" />
                            <stop offset="100%" stop-color="#0f172a" />
                        </linearGradient>
                        <linearGradient id="saCubeLeft" x1="78" y1="84" x2="140" y2="162" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#1e293b" />
                            <stop offset="100%" stop-color="#020617" />
                        </linearGradient>
                        <linearGradient id="saCubeRight" x1="140" y1="84" x2="202" y2="162" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#0f172a" />
                            <stop offset="100%" stop-color="#090d16" />
                        </linearGradient>
                    </defs>

                    <g class="sa-holo-ring" style="transform-origin: 140px 104px;">
                        <ellipse cx="140" cy="104" rx="108" ry="42" stroke="#22D3EE" stroke-opacity="0.4" stroke-width="1.3" stroke-dasharray="7 5" />
                        <ellipse cx="140" cy="104" rx="86" ry="30" stroke="#E9F96B" stroke-opacity="0.45" stroke-width="1.3" stroke-dasharray="5 4" />
                    </g>

                    <g class="sa-core-float">
                        <polygon points="140,48 194,78 140,108 86,78" fill="url(#saCubeTop)" stroke="#E9F96B" stroke-opacity="0.7" stroke-width="1.4" />
                        <polygon points="86,78 140,108 140,162 86,132" fill="url(#saCubeLeft)" stroke="#22D3EE" stroke-opacity="0.55" stroke-width="1.2" />
                        <polygon points="140,108 194,78 194,132 140,162" fill="url(#saCubeRight)" stroke="#818CF8" stroke-opacity="0.55" stroke-width="1.2" />
                        <circle cx="140" cy="78" r="10" fill="#E9F96B" fill-opacity="0.22" stroke="#E9F96B" stroke-width="1.5" />
                        <circle cx="140" cy="78" r="4.5" fill="#E9F96B" />
                    </g>

                    <circle r="3" fill="#E9F96B">
                        <animateMotion dur="4.2s" repeatCount="indefinite" path="M34,104 C56,64 224,64 246,104 C224,144 56,144 34,104" />
                    </circle>
                    <circle r="2.8" fill="#22D3EE">
                        <animateMotion dur="5s" repeatCount="indefinite" path="M246,104 C224,144 56,144 34,104 C56,64 224,64 246,104" />
                    </circle>
                </svg>
            </div>
        </div>

        <h1 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900 dark:text-white">
            Developer Sign In
        </h1>
        <p class="mt-1 font-mono text-[11px] text-slate-600 dark:text-slate-300">
            <span>superadmin@platform-core</span> · <span class="font-semibold text-emerald-700 dark:text-[#e9f96b]">x_* live</span>
            <span class="sa-terminal-cursor ml-1" aria-hidden="true"></span>
        </p>

        <form method="POST" action="{{ route('superadmin.login.store') }}"
              class="mt-6 w-full max-w-sm space-y-3.5 text-left"
              x-data="{ signingIn: false, showPassword: false }"
              @submit="signingIn = true">
            @csrf

            @if (! empty($activeMillUser))
                <div class="rounded-2xl border border-amber-500/40 bg-amber-500/15 px-4 py-2 text-xs text-amber-900 backdrop-blur-md dark:text-amber-200">
                    Currently signed in as <strong>{{ $activeMillUser->name }}</strong>. Submitting below switches to Developer Super-Admin.
                </div>
            @endif

            <div>
                <label for="sa_email" class="sr-only">Developer Username or Email</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-slate-500 dark:text-slate-300">
                        <x-icon name="shield" :size="16" />
                    </span>
                    <input id="sa_email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username"
                           placeholder="Developer username or email…"
                           class="w-full rounded-full border border-slate-300/80 bg-white/75 py-3 ps-11 pe-4 text-sm text-slate-900 placeholder-slate-500 shadow-sm backdrop-blur-md transition focus:border-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-slate-900/15 dark:border-white/20 dark:bg-white/10 dark:text-white dark:placeholder-slate-300/80 dark:focus:border-[#e9f96b] dark:focus:bg-white/15 dark:focus:ring-[#e9f96b]/25">
                </div>
                <x-input-error :messages="$errors->get('email')" class="mt-1.5 ps-3" />
            </div>

            <div>
                <label for="sa_password" class="sr-only">Password</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-slate-500 dark:text-slate-300">
                        <x-icon name="lock" :size="16" />
                    </span>
                    <input id="sa_password" name="password"
                           x-bind:type="showPassword ? 'text' : 'password'"
                           required autocomplete="current-password"
                           placeholder="Developer password…"
                           class="w-full rounded-full border border-slate-300/80 bg-white/75 py-3 ps-11 pe-11 text-sm text-slate-900 placeholder-slate-500 shadow-sm backdrop-blur-md transition focus:border-slate-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-slate-900/15 dark:border-white/20 dark:bg-white/10 dark:text-white dark:placeholder-slate-300/80 dark:focus:border-[#e9f96b] dark:focus:bg-white/15 dark:focus:ring-[#e9f96b]/25">
                    <button type="button"
                            @click="showPassword = ! showPassword"
                            aria-label="Toggle password visibility"
                            class="absolute inset-y-0 right-2.5 my-auto flex h-8 w-8 items-center justify-center rounded-full text-slate-500 hover:bg-black/5 dark:text-slate-300 dark:hover:bg-white/10">
                        <span x-show="! showPassword"><x-icon name="eye" :size="16" /></span>
                        <span x-show="showPassword" x-cloak><x-icon name="eye-off" :size="16" /></span>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-1.5 ps-3" />
            </div>

            <button type="submit"
                    x-bind:disabled="signingIn"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-slate-950 px-5 py-3 text-sm font-bold text-white shadow-lg transition hover:bg-slate-800 dark:bg-[#e9f96b] dark:text-slate-950 dark:hover:bg-[#f2ff85]">
                <span class="inline-flex items-center gap-2" x-show="! signingIn">
                    <span>Enter Control Plane</span>
                    <x-icon name="arrow-right" :size="16" />
                </span>
                <span class="inline-flex items-center gap-2" x-show="signingIn" x-cloak>
                    <img src="{{ asset('assets/gif/spinner-light.gif') }}" alt="" width="16" height="16" class="h-4 w-4" />
                    <span>Authenticating…</span>
                </span>
            </button>
        </form>

        @if (app()->isLocal())
            @php
                $rootPass = filled(env('ROOT_PASSWORD')) ? (string) env('ROOT_PASSWORD') : 'password';
            @endphp
            <div class="mt-4 flex flex-wrap items-center justify-center gap-2 text-xs"
                 x-data="{
                     fillSuper(u, p) {
                         document.getElementById('sa_email').value = u;
                         document.getElementById('sa_password').value = p;
                     }
                 }">
                <button type="button" @click="fillSuper('superadmin', 'password')"
                        class="rounded-full border border-slate-300/80 bg-white/60 px-3 py-1 font-mono text-[11px] font-semibold text-slate-700 backdrop-blur-md transition hover:bg-white dark:border-white/15 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/20">
                    Fill superadmin
                </button>
                <button type="button" @click="fillSuper('root', @js($rootPass))"
                        class="rounded-full border border-slate-300/80 bg-white/60 px-3 py-1 font-mono text-[11px] font-semibold text-slate-700 backdrop-blur-md transition hover:bg-white dark:border-white/15 dark:bg-white/10 dark:text-slate-200 dark:hover:bg-white/20">
                    Fill root
                </button>
            </div>
        @endif
    </main>

    {{-- Minimal Footer --}}
    <footer class="relative z-20 mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 text-[11px] font-medium text-slate-600 dark:text-slate-400">
        <span>© {{ date('Y') }} {{ config('app.name') }} · Root Auth</span>
        <span class="font-mono">x_profiles · x_products · x_audits</span>
    </footer>
</div>
</body>
</html>
