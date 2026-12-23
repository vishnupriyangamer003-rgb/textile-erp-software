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
<body class="min-h-screen bg-[#ebece7] font-sans text-slate-900 antialiased transition-colors duration-200 selection:bg-cyan-500/30 dark:bg-slate-950 dark:text-slate-100">
<div x-data class="relative flex min-h-screen flex-col items-center justify-center overflow-x-hidden px-4 py-6 sm:px-6 sm:py-10">
    {{-- Theme switcher (top-right, above backdrop) --}}
    <div class="fixed right-5 top-5 z-30">
        <button type="button"
                class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-xl border border-slate-300 bg-white/90 text-slate-700 shadow-sm backdrop-blur transition hover:bg-white hover:text-slate-950 dark:border-slate-700 dark:bg-slate-900/85 dark:text-slate-300 dark:hover:border-cyan-500/50 dark:hover:text-white"
                @click="$store.theme.toggle()"
                :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                aria-label="Toggle colour theme">
            <span class="pointer-events-none" x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="17" /></span>
            <span class="pointer-events-none" x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="17" /></span>
        </button>
    </div>
    {{-- Blurred ambient pattern + tech circuit / telemetry backdrop --}}
    <div class="pointer-events-none absolute inset-0 scale-105 bg-repeat opacity-[0.10] blur-[2px] dark:opacity-[0.14] dark:invert"
         style="background-image: url('{{ asset('assets/svg/jacquard-pattern.svg') }}'); background-size: 300px 300px;" aria-hidden="true"></div>
    <div class="pointer-events-none absolute inset-0 opacity-35 blur-xl"
         style="background-image: radial-gradient(circle at 20% 20%, rgba(34,211,238,0.28), transparent 45%), radial-gradient(circle at 80% 80%, rgba(233,249,107,0.20), transparent 45%);" aria-hidden="true"></div>
    <div class="pointer-events-none absolute inset-0 opacity-30"
         style="background-image: linear-gradient(to right, rgba(148,163,184,0.08) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.08) 1px, transparent 1px); background-size: 36px 36px;" aria-hidden="true"></div>

    <div class="relative z-10 grid w-full max-w-4xl overflow-hidden rounded-2xl border border-cyan-500/25 bg-slate-900/85 shadow-2xl backdrop-blur-xl lg:grid-cols-[1.05fr_1fr]">
        {{-- Left: Tech animation & platform telemetry --}}
        <div class="relative flex flex-col justify-between border-b border-slate-800 bg-slate-950/70 p-6 lg:border-b-0 lg:border-r lg:p-8">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <img src="{{ asset('assets/developer-logo.png') }}"
                         alt="Developer Logo"
                         width="40"
                         height="40"
                         class="h-10 w-10 shrink-0 rounded-xl border border-amber-400/35 bg-[#121212] object-cover shadow-lg shadow-amber-500/15" />
                    <div>
                        <div class="text-xs font-bold uppercase tracking-[0.18em] text-cyan-400">Platform Core</div>
                        <div class="text-sm font-bold text-white">{{ config('app.name') }} Control</div>
                    </div>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-300">
                    <span class="h-1.5 w-1.5 animate-ping rounded-full bg-emerald-400"></span>
                    x_* Live
                </span>
            </div>

            <div class="my-4 flex flex-col items-center justify-center text-center">
                {{-- Interactive 3D Developer Control-Plane Showcase --}}
                <div class="sa-3d-stage w-full max-w-[300px]"
                     x-data="{
                         rx: 0,
                         ry: 0,
                         reducedMotion() {
                             return document.documentElement.classList.contains('no-motion')
                                 || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                         },
                         onMove(e) {
                             if (this.reducedMotion()) return;
                             const rect = this.$el.getBoundingClientRect();
                             const px = (e.clientX - rect.left) / rect.width - 0.5;
                             const py = (e.clientY - rect.top) / rect.height - 0.5;
                             this.rx = Number((-py * 12).toFixed(2));
                             this.ry = Number((px * 14).toFixed(2));
                         },
                         onLeave() {
                             this.rx = 0;
                             this.ry = 0;
                         }
                     }"
                     @mousemove="onMove($event)"
                     @mouseleave="onLeave()">
                    <div class="sa-3d-card group relative overflow-hidden rounded-2xl border border-cyan-500/30 bg-gradient-to-br from-slate-950 via-slate-900 to-slate-950 shadow-2xl shadow-cyan-500/15"
                         :style="`--sa-rx: ${rx}deg; --sa-ry: ${ry}deg;`">
                        {{-- Subtle isometric cyber-grid backdrop --}}
                        <div class="pointer-events-none absolute inset-0 opacity-35"
                             style="background-image: radial-gradient(circle at 50% 48%, rgba(34,211,238,0.22), transparent 60%), radial-gradient(circle at 70% 30%, rgba(233,249,107,0.14), transparent 50%), linear-gradient(to right, rgba(34,211,238,0.08) 1px, transparent 1px), linear-gradient(to bottom, rgba(34,211,238,0.08) 1px, transparent 1px); background-size: auto, auto, 22px 22px, 22px 22px;"></div>

                        {{-- Futuristic 3D-Isometric Developer Control-Plane SVG --}}
                        <svg class="relative z-10 h-48 w-full select-none" viewBox="0 0 360 210" fill="none" role="img" aria-label="3D Isometric Developer Control-Plane Core">
                            <defs>
                                <linearGradient id="saCubeTop" x1="120" y1="44" x2="240" y2="112" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#1e293b" />
                                    <stop offset="55%" stop-color="#0f172a" />
                                    <stop offset="100%" stop-color="#082f49" />
                                </linearGradient>
                                <linearGradient id="saCubeLeft" x1="112" y1="86" x2="180" y2="162" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#0b1120" />
                                    <stop offset="100%" stop-color="#111827" />
                                </linearGradient>
                                <linearGradient id="saCubeRight" x1="180" y1="104" x2="248" y2="162" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#162032" />
                                    <stop offset="100%" stop-color="#0f172a" />
                                </linearGradient>
                                <radialGradient id="saCoreGlow" cx="50%" cy="50%" r="50%">
                                    <stop offset="0%" stop-color="#E9F96B" stop-opacity="0.95" />
                                    <stop offset="55%" stop-color="#22D3EE" stop-opacity="0.55" />
                                    <stop offset="100%" stop-color="#22D3EE" stop-opacity="0" />
                                </radialGradient>
                            </defs>

                            {{-- Outer holographic base rings --}}
                            <ellipse cx="180" cy="148" rx="116" ry="34" stroke="#22D3EE" stroke-opacity="0.28" stroke-width="1.25" class="sa-holo-ring" />
                            <ellipse cx="180" cy="148" rx="90" ry="26" stroke="#E9F96B" stroke-opacity="0.4" stroke-width="1.25" class="sa-circuit-pulse" />
                            <ellipse cx="180" cy="148" rx="64" ry="18" stroke="#22D3EE" stroke-opacity="0.55" stroke-width="1" />

                            {{-- Animated data packet circuit traces to corner nodes --}}
                            <path d="M40 58 H92 L118 82" stroke="#22D3EE" stroke-opacity="0.7" stroke-width="1.5" class="sa-circuit-pulse" />
                            <path d="M320 58 H268 L242 82" stroke="#E9F96B" stroke-opacity="0.75" stroke-width="1.5" class="sa-circuit-pulse" />
                            <path d="M44 162 H102 L126 142" stroke="#E9F96B" stroke-opacity="0.6" stroke-width="1.4" class="sa-circuit-pulse" />
                            <path d="M316 162 H258 L234 142" stroke="#22D3EE" stroke-opacity="0.7" stroke-width="1.4" class="sa-circuit-pulse" />

                            {{-- Corner telemetry nodes --}}
                            <circle cx="40" cy="58" r="4" fill="#22D3EE" class="sa-circuit-node" style="transform-origin: 40px 58px;" />
                            <circle cx="320" cy="58" r="4" fill="#E9F96B" class="sa-circuit-node" style="transform-origin: 320px 58px;" />
                            <circle cx="44" cy="162" r="3.5" fill="#E9F96B" class="sa-circuit-node" style="transform-origin: 44px 162px;" />
                            <circle cx="316" cy="162" r="3.5" fill="#22D3EE" class="sa-circuit-node" style="transform-origin: 316px 162px;" />

                            {{-- Multi-layered 3D Isometric Obsidian Server Cube --}}
                            <g class="sa-core-float">
                                {{-- Cube shadow on holo plane --}}
                                <polygon points="180,174 124,144 180,116 236,144" fill="#020617" fill-opacity="0.75" />

                                {{-- Left face --}}
                                <polygon points="122,82 180,112 180,164 122,134" fill="url(#saCubeLeft)" stroke="#22D3EE" stroke-opacity="0.45" stroke-width="1.2" />
                                {{-- Left server rack blades & LEDs --}}
                                <line x1="132" y1="100" x2="170" y2="120" stroke="#334155" stroke-width="2" stroke-linecap="round" />
                                <line x1="132" y1="112" x2="170" y2="132" stroke="#334155" stroke-width="2" stroke-linecap="round" />
                                <line x1="132" y1="124" x2="170" y2="144" stroke="#334155" stroke-width="2" stroke-linecap="round" />
                                <circle cx="136" cy="102" r="2" fill="#E9F96B" class="sa-circuit-node" style="transform-origin: 136px 102px;" />
                                <circle cx="136" cy="114" r="2" fill="#22D3EE" class="sa-circuit-node" style="transform-origin: 136px 114px;" />
                                <circle cx="136" cy="126" r="2" fill="#E9F96B" class="sa-circuit-node" style="transform-origin: 136px 126px;" />

                                {{-- Right face --}}
                                <polygon points="238,82 180,112 180,164 238,134" fill="url(#saCubeRight)" stroke="#E9F96B" stroke-opacity="0.45" stroke-width="1.2" />
                                {{-- Right face telemetry bars --}}
                                <line x1="192" y1="118" x2="226" y2="100" stroke="#22D3EE" stroke-opacity="0.65" stroke-width="2" stroke-linecap="round" />
                                <line x1="192" y1="130" x2="220" y2="115" stroke="#E9F96B" stroke-opacity="0.75" stroke-width="2" stroke-linecap="round" />
                                <line x1="192" y1="142" x2="226" y2="124" stroke="#22D3EE" stroke-opacity="0.45" stroke-width="2" stroke-linecap="round" />

                                {{-- Top face --}}
                                <polygon points="180,52 238,82 180,112 122,82" fill="url(#saCubeTop)" stroke="#22D3EE" stroke-opacity="0.7" stroke-width="1.4" />
                                <polygon points="180,62 220,82 180,102 140,82" fill="none" stroke="#E9F96B" stroke-opacity="0.55" stroke-width="1" stroke-dasharray="4 4" />

                                {{-- Floating holographic energy cap & animated SVG core --}}
                                <polygon points="180,34 218,54 180,74 142,54" fill="#22D3EE" fill-opacity="0.08" stroke="#E9F96B" stroke-opacity="0.7" stroke-width="1.2" />
                                <circle cx="180" cy="64" r="22" fill="url(#saCoreGlow)" />
                                <circle cx="180" cy="64" r="7" fill="#E9F96B" class="sa-circuit-node" style="transform-origin: 180px 64px;" />
                                <circle cx="180" cy="64" r="13" stroke="#22D3EE" stroke-opacity="0.85" stroke-width="1.5" class="sa-holo-ring" />
                            </g>
                        </svg>

                        {{-- Acid-Lime #E9F96B live badge --}}
                        <div class="sa-3d-depth-layer absolute left-3 top-3 z-20 inline-flex items-center gap-1.5 rounded-full border border-[#E9F96B]/80 bg-[#E9F96B] px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-slate-950 shadow-lg shadow-[#E9F96B]/20">
                            <span class="h-1.5 w-1.5 rounded-full bg-slate-950"></span>
                            <span>Control-Plane Live</span>
                        </div>

                        <div class="sa-3d-depth-layer absolute inset-x-3 bottom-2.5 z-20 flex items-center justify-between font-mono text-[10px] text-slate-300">
                            <span class="rounded bg-slate-950/85 px-2 py-0.5 text-cyan-300 ring-1 ring-cyan-500/35">CORE // 3D-ISOMETRIC</span>
                            <span class="rounded bg-slate-950/85 px-2 py-0.5 text-[#E9F96B] ring-1 ring-[#E9F96B]/35">x_* SYNCED</span>
                        </div>
                    </div>
                </div>

                <h2 class="mt-3 text-lg font-bold tracking-tight text-white">
                    Developer Super-Admin Portal
                </h2>
                <p class="mt-1 max-w-xs text-xs leading-relaxed text-slate-400">
                    Configure B2B business modes, module kill-switches, custom product rules, and UI themes across every mill company.
                </p>

                {{-- Animated Developer Console Telemetry --}}
                <div class="mt-3 w-full rounded-xl border border-slate-800 bg-slate-950/90 px-3 py-2.5 text-left font-mono text-[11px] text-slate-300 shadow-inner">
                    <div class="flex items-center gap-1.5 text-[10px] text-slate-500">
                        <span class="h-2 w-2 rounded-full bg-rose-500/70"></span>
                        <span class="h-2 w-2 rounded-full bg-amber-400/70"></span>
                        <span class="h-2 w-2 rounded-full bg-[#e9f96b]"></span>
                        <span class="ml-1">superadmin@platform-core</span>
                    </div>
                    <div class="mt-1.5 text-cyan-300">$ erp:studio --sync x_controls</div>
                    <div class="text-slate-400">&gt; x_profiles, x_products, x_ui_themes <span class="text-[#e9f96b]">OK</span> <span class="sa-terminal-cursor" aria-hidden="true"></span></div>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-2 text-center font-mono text-[11px]">
                <div class="rounded-lg border border-slate-800 bg-slate-900/80 px-2 py-2">
                    <div class="text-[#e9f96b]">x_profiles</div>
                    <div class="text-slate-400">B2B / Freeze</div>
                </div>
                <div class="rounded-lg border border-slate-800 bg-slate-900/80 px-2 py-2">
                    <div class="text-cyan-400">x_products</div>
                    <div class="text-slate-400">Rules &amp; SKU</div>
                </div>
                <div class="rounded-lg border border-slate-800 bg-slate-900/80 px-2 py-2">
                    <div class="text-emerald-400">x_audits</div>
                    <div class="text-slate-400">Immutable</div>
                </div>
            </div>
        </div>

        {{-- Right: Super-Admin Sign-in Form --}}
        <div class="p-6 lg:p-8">
            <div class="mb-5 flex items-center justify-between">
                <div>
                    <p class="font-mono text-[11px] font-bold uppercase tracking-[0.18em] text-cyan-400">
                        Root Auth // /super-admin
                    </p>
                    <h1 class="mt-1 text-2xl font-bold text-white">Developer Sign In</h1>
                </div>
                <a href="{{ route('login') }}"
                   class="rounded-lg border border-slate-700 bg-slate-800/80 px-2.5 py-1.5 text-xs font-medium text-slate-300 transition hover:border-cyan-500/50 hover:text-white">
                    ← Mill Login
                </a>
            </div>

            <form method="POST" action="{{ route('superadmin.login.store') }}"
                  class="space-y-4"
                  x-data="{ signingIn: false, showPassword: false }"
                  @submit="signingIn = true">
                @csrf

                @if (! empty($activeMillUser))
                    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-200">
                        Currently signed in as <strong>{{ $activeMillUser->name }}</strong>. Signing in below will switch to your Developer Super-Admin session.
                    </div>
                @endif

                <div>
                    <label for="sa_email" class="block text-xs font-semibold uppercase tracking-wider text-slate-300">
                        Developer Username or Email
                    </label>
                    <div class="relative mt-1.5">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <x-icon name="shield" :size="16" />
                        </span>
                        <input id="sa_email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username"
                               placeholder="superadmin or root"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950/90 py-2.5 ps-9 pe-3 text-sm text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-500/30">
                    </div>
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </div>

                <div>
                    <label for="sa_password" class="block text-xs font-semibold uppercase tracking-wider text-slate-300">
                        Password
                    </label>
                    <div class="relative mt-1.5">
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <x-icon name="lock" :size="16" />
                        </span>
                        <input id="sa_password" name="password"
                               x-bind:type="showPassword ? 'text' : 'password'"
                               required autocomplete="current-password"
                               placeholder="Enter developer password"
                               class="w-full rounded-xl border border-slate-700 bg-slate-950/90 py-2.5 ps-9 pe-10 text-sm text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none focus:ring-2 focus:ring-cyan-500/30">
                        <button type="button"
                                @click="showPassword = ! showPassword"
                                aria-label="Toggle password visibility"
                                class="absolute inset-y-0 right-1.5 my-auto flex h-8 w-8 items-center justify-center rounded-md text-slate-400 hover:bg-slate-800 hover:text-white">
                            <span x-show="! showPassword"><x-icon name="eye" :size="16" /></span>
                            <span x-show="showPassword" x-cloak><x-icon name="eye-off" :size="16" /></span>
                        </button>
                    </div>
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <button type="submit"
                        x-bind:disabled="signingIn"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-cyan-500 to-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-lg shadow-cyan-500/20 transition hover:from-cyan-400 hover:to-indigo-500">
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
                <div class="mt-4 rounded-xl border border-cyan-500/25 bg-slate-950/70 p-3 text-xs"
                     x-data="{
                         fillSuper(u, p) {
                             document.getElementById('sa_email').value = u;
                             document.getElementById('sa_password').value = p;
                         }
                     }">
                    <div class="mb-2 flex items-center justify-between font-mono text-[11px] text-cyan-400">
                        <span>LOCAL DEV SUPER-ADMIN</span>
                        <span>1-click fill</span>
                    </div>
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-800 bg-slate-900/90 px-2.5 py-1.5">
                            <div class="min-w-0">
                                <div class="font-semibold text-white">Developer Super-Admin</div>
                                <div class="font-mono text-[11px] text-slate-400">User: <span class="text-cyan-300">superadmin</span> · Pass: <span class="text-cyan-300">password</span></div>
                            </div>
                            <button type="button" @click="fillSuper('superadmin', 'password')"
                                    class="rounded border border-cyan-500/40 bg-cyan-500/10 px-2 py-1 font-semibold text-cyan-300 hover:bg-cyan-500/20">Fill</button>
                        </div>
                        <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-800 bg-slate-900/90 px-2.5 py-1.5">
                            <div class="min-w-0">
                                <div class="font-semibold text-white">Root Super-Admin</div>
                                <div class="font-mono text-[11px] text-slate-400">User: <span class="text-cyan-300">root</span> · Pass: <span class="text-cyan-300">{{ $rootPass }}</span></div>
                            </div>
                            <button type="button" @click="fillSuper('root', @js($rootPass))"
                                    class="rounded border border-cyan-500/40 bg-cyan-500/10 px-2 py-1 font-semibold text-cyan-300 hover:bg-cyan-500/20">Fill</button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
</body>
</html>
