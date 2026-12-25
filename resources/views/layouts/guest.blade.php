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
    // Phase 29 — presentation bundle for the sign-in screen (defaults when
    // no theme row exists, so unthemed installs render exactly as before).
    $uiTheme = erp_theme();
    // Branded background, if any: server-generated branding/{companyId}/…
    // path only — hostile URLs are refused and render as no background.
    $loginBackgroundUrl = erp_branding_image_url($uiTheme['login_background_path'] ?? null);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $uiTheme['exists'] ? (string) $uiTheme['locale'] : app()->getLocale()) }}"
      data-design-style="{{ $uiTheme['exists'] ? ($uiTheme['design_style'] ?? 'default') : 'default' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · '.config('app.name') : 'Sign in · '.config('app.name') }}</title>

        {{-- Apply the stored theme before paint so there is no white flash.
             Same localStorage key as the main application shell.
             Phase 29: the company's server-side default_theme wins over the
             OS preference until the visitor toggles it themselves. --}}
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
            })();
        </script>

        <!-- Scripts -->
        @php
            $viteEntries = ['resources/css/app.css', 'resources/js/app.js'];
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

        {{-- Phase 29 — company theme block (CSS custom properties only; see
             layouts/app.blade.php). Emitted only when a theme row exists.
             The font string is config-sourced (server controlled), hence the
             raw echo. --}}
        @if ($uiTheme['exists'])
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
    <body class="font-sans">
        <x-preloader />
        <div x-data class="relative min-h-dvh overflow-x-hidden bg-gradient-to-br from-teal-500/20 via-brand-500/15 to-cyan-500/20 text-surface-ink dark:from-slate-950 dark:via-indigo-950/60 dark:to-slate-950 lg:h-dvh lg:overflow-hidden">
            {{-- Phase 29 — branded sign-in backdrop (behind every other layer,
                 with a blurred soft-opacity wash so the card stays readable). --}}
            @if ($loginBackgroundUrl)
                <div class="pointer-events-none absolute inset-0 scale-105 bg-cover bg-center opacity-35 blur-sm dark:opacity-25"
                     style="background-image: url('{{ $loginBackgroundUrl }}');" aria-hidden="true"></div>
                <div class="pointer-events-none absolute inset-0 bg-surface-base/65 dark:bg-surface-base/75" aria-hidden="true"></div>
            @else
                <img src="{{ asset('assets/svg/jacquard-pattern.svg') }}"
                     alt=""
                     class="pointer-events-none absolute inset-0 h-full w-full scale-105 object-cover opacity-[0.14] blur-[2px] dark:opacity-[0.18] dark:invert"
                     aria-hidden="true" />
            @endif

            {{-- Subtle atmospheric backdrop across the viewport --}}
            <div class="mesh-bg pointer-events-none absolute inset-0 opacity-75 dark:opacity-90" aria-hidden="true"></div>
            <div class="pointer-events-none absolute inset-0 bg-surface-base/55 dark:bg-surface-base/70" aria-hidden="true"></div>

            <div class="relative z-10 mx-auto flex min-h-dvh w-full max-w-6xl items-center justify-center px-4 py-3 sm:px-6 sm:py-4 lg:h-dvh lg:py-4">
            <div class="relative grid w-full overflow-hidden rounded-3xl border border-surface-line/70 bg-surface-card shadow-2xl lg:max-h-[calc(100dvh-2rem)] lg:grid-cols-[1.08fr_1fr]">

                {{-- ----------------------------------------------------
                     Left visual showcase — framed dark textile canvas,
                     interactive 3D textile mill stage, animated
                     thread-flow overlay, and organic curved S-wave.
                ------------------------------------------------------- --}}
                <aside class="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-slate-950 via-indigo-950 to-teal-950 p-8 text-white lg:flex xl:p-10">
                    <div class="weave-grid pointer-events-none absolute inset-0 opacity-35" aria-hidden="true"></div>

                    {{-- Top brand mark --}}
                    <a href="{{ route('home') }}" class="relative z-10 inline-flex w-fit items-center gap-3 rounded-xl transition hover:opacity-90">
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-teal-400 via-brand-500 to-indigo-600 text-base font-black text-white shadow-lg shadow-brand-500/30 ring-1 ring-white/25">
                            T
                        </span>
                        <div class="leading-tight">
                            <span class="block text-sm font-bold tracking-tight text-white">{{ config('app.name') }}</span>
                            <span class="block text-[11px] font-medium uppercase tracking-[0.16em] text-teal-200/80">Textile ERP</span>
                        </div>
                    </a>

                    {{-- Centerpiece: Interactive 3D Textile Mill Showcase + headline --}}
                    <div class="relative z-10 my-auto max-w-md py-4 pr-6">
                        <div class="erp-3d-stage"
                             x-data="{
                                 reduced: window.matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.contains('no-motion'),
                                 tilt(e) {
                                     if (this.reduced) return;
                                     const r = $el.getBoundingClientRect();
                                     const px = (e.clientX - r.left) / r.width - 0.5;
                                     const py = (e.clientY - r.top) / r.height - 0.5;
                                     this.$refs.card.style.setProperty('--tilt-x', `${(-py * 7).toFixed(2)}deg`);
                                     this.$refs.card.style.setProperty('--tilt-y', `${(px * 9).toFixed(2)}deg`);
                                 },
                                 reset() {
                                     this.$refs.card.style.setProperty('--tilt-x', '0deg');
                                     this.$refs.card.style.setProperty('--tilt-y', '0deg');
                                 }
                             }"
                             @mousemove="tilt($event)"
                             @mouseleave="reset()">
                            <div x-ref="card"
                                 class="erp-3d-card relative overflow-hidden rounded-2xl border border-surface-line/80 bg-surface-card/75 p-4 shadow-card backdrop-blur-xl dark:border-white/10 dark:bg-surface-card/50">
                                <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-brand-400/60 to-transparent" aria-hidden="true"></div>

                                {{-- 3D Isometric Textile Mill SVG Showcase + Animated Thread-Flow --}}
                                <div class="relative overflow-hidden rounded-xl border border-indigo-400/25 bg-gradient-to-br from-slate-950 via-indigo-950/95 to-slate-900 shadow-inner">
                                    {{-- Ambient radial glow --}}
                                    <div class="pointer-events-none absolute -left-10 -top-10 h-36 w-36 rounded-full bg-indigo-500/25 blur-2xl" aria-hidden="true"></div>
                                    <div class="pointer-events-none absolute -bottom-10 -right-10 h-36 w-36 rounded-full bg-teal-400/20 blur-2xl" aria-hidden="true"></div>

                                    <svg viewBox="0 0 420 220" fill="none" xmlns="http://www.w3.org/2000/svg"
                                         class="relative z-10 block h-48 w-full sm:h-52 xl:h-56" role="img" aria-label="3D isometric textile mill with yarn cones, weaving loom, and fabric rolls">
                                        <defs>
                                            <linearGradient id="isoPlatformTop" x1="60" y1="70" x2="360" y2="195" gradientUnits="userSpaceOnUse">
                                                <stop offset="0%" stop-color="#312e81" stop-opacity="0.78" />
                                                <stop offset="50%" stop-color="#1e1b4b" stop-opacity="0.88" />
                                                <stop offset="100%" stop-color="#0f172a" stop-opacity="0.92" />
                                            </linearGradient>
                                            <linearGradient id="isoThreadA" x1="40" y1="60" x2="380" y2="180" gradientUnits="userSpaceOnUse">
                                                <stop offset="0%" stop-color="#f472b6" />
                                                <stop offset="50%" stop-color="#818cf8" />
                                                <stop offset="100%" stop-color="#2dd4bf" />
                                            </linearGradient>
                                            <linearGradient id="isoThreadB" x1="380" y1="40" x2="40" y2="190" gradientUnits="userSpaceOnUse">
                                                <stop offset="0%" stop-color="#38bdf8" />
                                                <stop offset="55%" stop-color="#a78bfa" />
                                                <stop offset="100%" stop-color="#fbbf24" />
                                            </linearGradient>
                                            <linearGradient id="coneRose" x1="0" y1="0" x2="1" y2="1">
                                                <stop offset="0%" stop-color="#fb7185" />
                                                <stop offset="100%" stop-color="#be123c" />
                                            </linearGradient>
                                            <linearGradient id="coneIndigo" x1="0" y1="0" x2="1" y2="1">
                                                <stop offset="0%" stop-color="#818cf8" />
                                                <stop offset="100%" stop-color="#4338ca" />
                                            </linearGradient>
                                            <linearGradient id="coneAmber" x1="0" y1="0" x2="1" y2="1">
                                                <stop offset="0%" stop-color="#fbbf24" />
                                                <stop offset="100%" stop-color="#d97706" />
                                            </linearGradient>
                                            <linearGradient id="fabricTeal" x1="0" y1="0" x2="1" y2="1">
                                                <stop offset="0%" stop-color="#2dd4bf" />
                                                <stop offset="100%" stop-color="#0f766e" />
                                            </linearGradient>
                                            <linearGradient id="fabricSky" x1="0" y1="0" x2="1" y2="1">
                                                <stop offset="0%" stop-color="#38bdf8" />
                                                <stop offset="100%" stop-color="#0369a1" />
                                            </linearGradient>
                                        </defs>

                                        {{-- Subtle isometric floor grid --}}
                                        <g stroke="#818cf8" stroke-opacity="0.14" stroke-width="1">
                                            <path d="M210 38 L376 122 L210 206 L44 122 Z" fill="url(#isoPlatformTop)" />
                                            <line x1="127" y1="80" x2="293" y2="164" />
                                            <line x1="85" y1="101" x2="251" y2="185" />
                                            <line x1="169" y1="59" x2="335" y2="143" />
                                            <line x1="127" y1="164" x2="293" y2="80" />
                                            <line x1="85" y1="143" x2="251" y2="59" />
                                            <line x1="169" y1="185" x2="335" y2="101" />
                                        </g>

                                        {{-- Isometric platform 3D extruded rim --}}
                                        <path d="M44 122 L210 206 L210 214 L44 130 Z" fill="#1e1b4b" stroke="#6366f1" stroke-opacity="0.35" />
                                        <path d="M376 122 L210 206 L210 214 L376 130 Z" fill="#0f172a" stroke="#2dd4bf" stroke-opacity="0.35" />

                                        {{-- Animated perimeter thread-flow border --}}
                                        <rect x="6" y="6" width="408" height="208" rx="10"
                                              stroke="url(#isoThreadA)" stroke-width="1.5" stroke-opacity="0.7" class="erp-thread-flow" />

                                        {{-- Layer 1 (Left): Multi-layered 3D Isometric Yarn Cones --}}
                                        <g class="erp-float-slow">
                                            {{-- Back Indigo Cone --}}
                                            <ellipse cx="104" cy="116" rx="15" ry="7.5" fill="#312e81" />
                                            <path d="M89 116 L97 64 L111 64 L119 116 Z" fill="url(#coneIndigo)" />
                                            <ellipse cx="104" cy="64" rx="7" ry="3.5" fill="#c7d2fe" />
                                            <ellipse cx="104" cy="64" rx="3" ry="1.5" fill="#1e1b4b" />
                                            <path d="M93 90 Q104 95 115 90" stroke="#e0e7ff" stroke-opacity="0.45" stroke-width="1" />
                                            <path d="M91 103 Q104 109 117 103" stroke="#e0e7ff" stroke-opacity="0.45" stroke-width="1" />

                                            {{-- Front-Left Rose Cone --}}
                                            <ellipse cx="78" cy="134" rx="16" ry="8" fill="#881337" />
                                            <path d="M62 134 L71 80 L85 80 L94 134 Z" fill="url(#coneRose)" />
                                            <ellipse cx="78" cy="80" rx="7" ry="3.5" fill="#fecdd3" />
                                            <ellipse cx="78" cy="80" rx="3" ry="1.5" fill="#4c0519" />
                                            <path d="M66 108 Q78 113 90 108" stroke="#ffe4e6" stroke-opacity="0.5" stroke-width="1" />
                                            <path d="M64 121 Q78 127 92 121" stroke="#ffe4e6" stroke-opacity="0.5" stroke-width="1" />

                                            {{-- Front-Right Amber Cone --}}
                                            <ellipse cx="122" cy="138" rx="14" ry="7" fill="#78350f" />
                                            <path d="M108 138 L115 88 L129 88 L136 138 Z" fill="url(#coneAmber)" />
                                            <ellipse cx="122" cy="88" rx="7" ry="3.2" fill="#fef3c7" />
                                            <ellipse cx="122" cy="88" rx="2.8" ry="1.4" fill="#451a03" />
                                            <path d="M111 114 Q122 119 133 114" stroke="#fef3c7" stroke-opacity="0.5" stroke-width="1" />
                                        </g>

                                        {{-- Layer 2 (Center): 3D Isometric Weaving Loom & Shuttle --}}
                                        <g>
                                            {{-- Loom base frame --}}
                                            <path d="M168 114 L224 86 L278 114 L222 142 Z" fill="#1e293b" stroke="#6366f1" stroke-width="1.2" />
                                            <path d="M168 114 L222 142 L222 154 L168 126 Z" fill="#0f172a" stroke="#4f46e5" stroke-opacity="0.6" />
                                            <path d="M278 114 L222 142 L222 154 L278 126 Z" fill="#1e1b4b" stroke="#2dd4bf" stroke-opacity="0.6" />

                                            {{-- Loom upright gantry pillars --}}
                                            <path d="M180 112 L180 72 L188 68 L188 108 Z" fill="#4f46e5" />
                                            <path d="M258 112 L258 72 L266 68 L266 108 Z" fill="#0ea5e9" />
                                            {{-- Top crossbeam --}}
                                            <path d="M180 72 L258 72 L266 68 L188 68 Z" fill="#818cf8" />

                                            {{-- Warp threads stretched across loom --}}
                                            <g stroke="#c7d2fe" stroke-opacity="0.55" stroke-width="1">
                                                <line x1="188" y1="86" x2="254" y2="118" />
                                                <line x1="196" y1="82" x2="262" y2="114" />
                                                <line x1="204" y1="78" x2="270" y2="110" />
                                                <line x1="180" y1="90" x2="246" y2="122" />
                                            </g>

                                            {{-- Glowing shuttle node --}}
                                            <g class="animate-pulse">
                                                <polygon points="216,96 232,96 238,102 222,102" fill="#2dd4bf" />
                                                <circle cx="226" cy="99" r="3" fill="#ffffff" />
                                            </g>
                                        </g>

                                        {{-- Layer 3 (Right): 3D Isometric Woven Fabric Rolls --}}
                                        <g class="erp-float-slow">
                                            {{-- Bottom Sky-Blue Fabric Roll --}}
                                            <path d="M284 128 L336 102 C343 105 347 115 342 124 L290 150 Z" fill="url(#fabricSky)" />
                                            <ellipse cx="287" cy="139" rx="7" ry="12" transform="rotate(-24 287 139)" fill="#bae6fd" stroke="#0284c7" stroke-width="1.5" />
                                            <ellipse cx="287" cy="139" rx="2.8" ry="5" transform="rotate(-24 287 139)" fill="#0f172a" />

                                            {{-- Top Teal Fabric Roll --}}
                                            <path d="M298 106 L348 81 C355 84 359 94 354 103 L304 128 Z" fill="url(#fabricTeal)" />
                                            <ellipse cx="301" cy="117" rx="7" ry="12" transform="rotate(-24 301 117)" fill="#99f6e4" stroke="#0d9488" stroke-width="1.5" />
                                            <ellipse cx="301" cy="117" rx="2.8" ry="5" transform="rotate(-24 301 117)" fill="#0f172a" />

                                            {{-- Draped woven fabric swatch --}}
                                            <path d="M312 124 L350 105 L368 134 L330 153 Z" fill="#14b8a6" fill-opacity="0.72" stroke="#5eead4" stroke-width="1" />
                                        </g>

                                        {{-- Animated SVG Thread-Flow Ribbons connecting Yarn -> Loom -> Fabric --}}
                                        <path d="M78 80 C110 46, 152 64, 188 86 C218 104, 248 80, 301 117"
                                              stroke="url(#isoThreadA)" stroke-width="2.2" stroke-linecap="round" class="erp-thread-flow" />
                                        <path d="M104 64 C142 42, 174 74, 218 98 C252 116, 274 92, 287 139"
                                              stroke="url(#isoThreadB)" stroke-width="1.8" stroke-linecap="round" class="erp-thread-flow" />
                                        <path d="M122 88 C154 78, 178 108, 226 100 C264 94, 290 132, 340 122"
                                              stroke="url(#isoThreadA)" stroke-width="1.5" stroke-opacity="0.75" stroke-linecap="round" class="erp-thread-flow" />
                                    </svg>

                                    {{-- Floating 3D mill telemetry badge --}}
                                    <div class="erp-float-slow pointer-events-none absolute left-3 top-3 z-20 inline-flex items-center gap-2 rounded-full border border-white/20 bg-slate-950/70 px-2.5 py-1 text-[11px] font-semibold text-white shadow-md backdrop-blur-md">
                                        <span class="h-2 w-2 rounded-full bg-emerald-400 shadow-[0_0_8px_#34d399]"></span>
                                        <span>Smart Mill Floor · 3D Live</span>
                                    </div>
                                </div>

                                {{-- Mill pipeline strip with colorful stage pills --}}
                                <div class="mt-3.5 flex flex-wrap items-center justify-between gap-2 border-t border-surface-line/60 pt-3">
                                    <div class="flex items-center gap-2">
                                        <img src="{{ asset('assets/svg/factory-machine.svg') }}" alt="" width="24" height="24" class="erp-float-slow h-6 w-6 opacity-85 dark:invert" aria-hidden="true" />
                                        <span class="text-[11px] font-semibold text-surface-soft">Live Mill Pipeline</span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-semibold">
                                        <span class="rounded-full border border-indigo-500/35 bg-indigo-500/12 px-2.5 py-0.5 text-indigo-700 dark:text-indigo-300">Yarn</span>
                                        <span class="text-surface-soft/70">→</span>
                                        <span class="rounded-full border border-cyan-500/35 bg-cyan-500/12 px-2.5 py-0.5 text-cyan-700 dark:text-cyan-300">Weave</span>
                                        <span class="text-surface-soft/70">→</span>
                                        <span class="rounded-full border border-emerald-500/35 bg-emerald-500/12 px-2.5 py-0.5 text-emerald-700 dark:text-emerald-300">QC</span>
                                        <span class="text-surface-soft/70">→</span>
                                        <span class="rounded-full border border-amber-500/35 bg-amber-500/12 px-2.5 py-0.5 text-amber-700 dark:text-amber-300">Dispatch</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <h2 class="erp-fade-up mt-4 text-balance text-2xl font-extrabold leading-[1.15] tracking-tight text-white xl:text-[1.75rem]">
                            Precision control
                            <span class="bg-gradient-to-r from-teal-300 via-cyan-300 to-indigo-300 bg-clip-text text-transparent">from fibre to dispatch.</span>
                        </h2>

                        {{-- Public showcase banner (DEMO_MODE=true only — placed on left showcase so right login form fits 100dvh) --}}
                        @if (config('demo.enabled'))
                            <div class="mt-3.5 rounded-xl border border-amber-300/30 bg-white/[0.07] p-3 text-[11px] leading-relaxed text-slate-200 backdrop-blur-md">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-amber-200">TextileERP — Live Portfolio Demo</span>
                                    <span class="shrink-0 rounded bg-amber-400/20 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-200">
                                        {{ config('demo.release_version') }}
                                    </span>
                                </div>
                                <p class="mt-1 text-slate-200/90">
                                    Multi-company textile mill ERP showcase with fictional demo data for recruiters and clients — no real mill, supplier, or customer data is used.
                                </p>
                                <p class="mt-1 text-amber-200/90">
                                    Hosted on a free tier; first load after idle may take ~30s to wake up.
                                    @if (config('demo.portfolio_url'))
                                        <a href="{{ config('demo.portfolio_url') }}" class="ms-1 font-semibold text-teal-300 underline hover:no-underline" target="_blank" rel="noopener">
                                            Portfolio →
                                        </a>
                                    @endif
                                </p>
                            </div>
                        @endif
                    </div>

                    {{-- Quiet footer --}}
                    <div class="relative z-10 flex items-center justify-between text-xs text-slate-300/80">
                        <span>© {{ date('Y') }} {{ config('app.name') }}</span>
                    </div>

                    {{-- Organic curved S-wave divider sweeping into the right card --}}
                    <svg class="pointer-events-none absolute -right-px top-0 z-20 hidden h-full w-20 text-surface-card lg:block"
                         viewBox="0 0 80 600" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M46,0 C-8,155 92,330 22,600 L80,600 L80,0 Z" fill="currentColor" />
                    </svg>
                </aside>

                {{-- ----------------------------------------------------
                     Right authentication panel
                ------------------------------------------------------- --}}
                <div class="relative flex min-h-full flex-col justify-center bg-surface-card px-5 py-4 sm:px-8 sm:py-5 lg:overflow-y-auto lg:px-10 lg:py-5">
                    {{-- Compact mobile brand + pinned theme switcher --}}
                    <div class="relative z-30 mb-3 flex items-center justify-between lg:absolute lg:right-5 lg:top-5 lg:mb-0">
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5 lg:hidden">
                            <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-sm font-black text-white shadow-md shadow-brand-500/30">T</span>
                            <span class="text-sm font-bold tracking-tight text-surface-ink">{{ config('app.name') }}</span>
                        </a>

                        <button type="button"
                                class="relative z-30 inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-xl border border-surface-line/80 bg-surface-base/75 text-surface-soft shadow-sm backdrop-blur transition hover:bg-surface-muted hover:text-surface-ink"
                                @click="$store.theme.toggle()"
                                :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                                aria-label="Toggle colour theme">
                            <span class="pointer-events-none" x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="17" /></span>
                            <span class="pointer-events-none" x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="17" /></span>
                        </button>
                    </div>

                    {{-- Clean aligned form container --}}
                    <main class="mx-auto w-full max-w-[440px]">
                        <div class="erp-fade-up w-full">
                            {{ $slot }}
                        </div>
                    </main>

                    {{-- Bottom spacer / mobile copyright --}}
                    <p class="mt-2 text-center text-xs text-surface-soft lg:hidden">
                        © {{ date('Y') }} {{ config('app.name') }}
                    </p>
                </div>
            </div>
            </div>
        </div>
    </body>
</html>
