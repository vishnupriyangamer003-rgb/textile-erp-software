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

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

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
        <div class="relative min-h-dvh lg:h-dvh overflow-x-hidden lg:overflow-hidden bg-surface-base text-surface-ink">
            {{-- Phase 29 — branded sign-in backdrop (behind every other layer,
                 with a surface wash so the card always stays readable). --}}
            @if ($loginBackgroundUrl)
                <div class="pointer-events-none absolute inset-0 bg-cover bg-center"
                     style="background-image: url('{{ $loginBackgroundUrl }}');" aria-hidden="true"></div>
                <div class="pointer-events-none absolute inset-0 bg-surface-base/70 dark:bg-surface-base/80" aria-hidden="true"></div>
            @endif

            {{-- Subtle atmospheric backdrop across the viewport --}}
            <div class="mesh-bg pointer-events-none absolute inset-0 opacity-75 dark:opacity-90" aria-hidden="true"></div>
            <div class="pointer-events-none absolute inset-0 bg-surface-base/55 dark:bg-surface-base/70" aria-hidden="true"></div>

            <div class="relative grid min-h-dvh lg:h-dvh lg:grid-cols-[1.12fr_1fr]">

                {{-- ----------------------------------------------------
                     Left visual showcase — clean brand monogram, woven
                     warp-and-weft lattice, Lottie running stitch, and
                     a single operational headline.
                ------------------------------------------------------- --}}
                <aside class="relative hidden h-full flex-col justify-between overflow-hidden border-r border-surface-line/70 bg-surface-card/45 p-8 backdrop-blur-xl dark:bg-surface-base/55 lg:flex xl:p-10">
                    <div class="weave-grid pointer-events-none absolute inset-0" aria-hidden="true"></div>

                    {{-- Top brand mark --}}
                    <a href="{{ route('home') }}" class="relative z-10 inline-flex w-fit items-center gap-3 rounded-xl transition hover:opacity-90">
                        <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-brand-500 via-brand-600 to-brand-700 text-base font-black text-white shadow-lg shadow-brand-500/30 ring-1 ring-white/25">
                            T
                        </span>
                        <div class="leading-tight">
                            <span class="block text-sm font-bold tracking-tight text-surface-ink">{{ config('app.name') }}</span>
                            <span class="block text-[11px] font-medium uppercase tracking-[0.16em] text-surface-soft">Textile ERP</span>
                        </div>
                    </a>

                    {{-- Centerpiece: Bespoke textile weave artwork + headline --}}
                    <div class="relative z-10 my-auto max-w-lg py-4">
                        <div class="relative overflow-hidden rounded-2xl border border-surface-line/80 bg-surface-card/70 p-5 shadow-card backdrop-blur-xl dark:border-white/10 dark:bg-surface-card/45">
                            <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-brand-400/60 to-transparent" aria-hidden="true"></div>

                            {{-- Bespoke warp-and-weft geometric SVG lattice --}}
                            <svg viewBox="0 0 420 156" fill="none" xmlns="http://www.w3.org/2000/svg"
                                 class="h-auto w-full text-brand-500" aria-hidden="true">
                                <defs>
                                    <linearGradient id="warpGrad" x1="0" y1="0" x2="420" y2="156" gradientUnits="userSpaceOnUse">
                                        <stop offset="0%" stop-color="#6366f1" stop-opacity="0.85" />
                                        <stop offset="52%" stop-color="#7c3aed" stop-opacity="0.7" />
                                        <stop offset="100%" stop-color="#0d9488" stop-opacity="0.85" />
                                    </linearGradient>
                                    <linearGradient id="weftGrad" x1="420" y1="0" x2="0" y2="156" gradientUnits="userSpaceOnUse">
                                        <stop offset="0%" stop-color="#0891b2" stop-opacity="0.55" />
                                        <stop offset="100%" stop-color="#4f46e5" stop-opacity="0.55" />
                                    </linearGradient>
                                </defs>

                                {{-- Subtle horizontal weft threads --}}
                                <g stroke="currentColor" stroke-opacity="0.14" stroke-width="1">
                                    <line x1="12" y1="24" x2="408" y2="24" />
                                    <line x1="12" y1="50" x2="408" y2="50" />
                                    <line x1="12" y1="78" x2="408" y2="78" />
                                    <line x1="12" y1="106" x2="408" y2="106" />
                                    <line x1="12" y1="132" x2="408" y2="132" />
                                </g>

                                {{-- Subtle vertical warp threads --}}
                                <g stroke="currentColor" stroke-opacity="0.12" stroke-width="1">
                                    <line x1="56" y1="12" x2="56" y2="144" />
                                    <line x1="112" y1="12" x2="112" y2="144" />
                                    <line x1="168" y1="12" x2="168" y2="144" />
                                    <line x1="224" y1="12" x2="224" y2="144" />
                                    <line x1="280" y1="12" x2="280" y2="144" />
                                    <line x1="336" y1="12" x2="336" y2="144" />
                                    <line x1="392" y1="12" x2="392" y2="144" />
                                </g>

                                {{-- Interlocking woven sine ribbons (animated thread flow) --}}
                                <path d="M16 78 C64 22, 112 22, 160 78 C208 134, 256 134, 304 78 C340 36, 376 36, 404 78"
                                      stroke="url(#warpGrad)" stroke-width="2.5" stroke-linecap="round" class="erp-thread-flow" />
                                <path d="M16 78 C64 134, 112 134, 160 78 C208 22, 256 22, 304 78 C340 120, 376 120, 404 78"
                                      stroke="url(#weftGrad)" stroke-width="2" stroke-linecap="round" stroke-dasharray="6 6" class="erp-thread-flow" />
                                <path d="M16 50 C88 50, 128 106, 210 106 C292 106, 332 50, 404 50"
                                      stroke="url(#warpGrad)" stroke-width="1.5" stroke-opacity="0.45" stroke-linecap="round" />

                                {{-- Shuttle nodes at weave intersections --}}
                                <circle cx="160" cy="78" r="5" class="fill-surface-card stroke-brand-500 animate-pulse" stroke-width="2.5" />
                                <circle cx="304" cy="78" r="5" class="fill-surface-card" stroke="#0d9488" stroke-width="2.5" />
                                <circle cx="56" cy="50" r="3" class="fill-brand-500/70" />
                                <circle cx="224" cy="106" r="3" class="fill-cyan-500/70" />
                            </svg>

                            {{-- Animated running stitch — public/assets/lottie/stitch.json --}}
                            <lottie-player
                                src="{{ asset('assets/lottie/stitch.json') }}"
                                autoplay
                                loop
                                aria-hidden="true"
                                class="mt-2 block h-14 w-full">
                            </lottie-player>

                            {{-- Animated textile mill workflow strip --}}
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-surface-line/60 pt-3">
                                <div class="flex items-center gap-2">
                                    <img src="{{ asset('assets/svg/factory-machine.svg') }}" alt="" width="24" height="24" class="erp-float-slow h-6 w-6 opacity-85 dark:invert" aria-hidden="true" />
                                    <span class="text-[11px] font-semibold text-surface-soft">Live Mill Pipeline</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-semibold text-surface-ink">
                                    <span class="rounded-full border border-surface-line bg-surface-base/70 px-2 py-0.5">Yarn</span>
                                    <span class="text-brand-500">→</span>
                                    <span class="rounded-full border border-surface-line bg-surface-base/70 px-2 py-0.5">Weave</span>
                                    <span class="text-brand-500">→</span>
                                    <span class="rounded-full border border-surface-line bg-surface-base/70 px-2 py-0.5">QC</span>
                                    <span class="text-brand-500">→</span>
                                    <span class="rounded-full border border-brand-500/30 bg-brand-500/10 px-2 py-0.5 text-brand-600 dark:text-brand-300">Dispatch</span>
                                </div>
                            </div>
                        </div>

                        <h2 class="erp-fade-up mt-5 text-balance text-2xl font-extrabold leading-[1.15] tracking-tight text-surface-ink xl:text-[2rem]">
                            Precision control
                            <span class="gradient-text">from fibre to dispatch.</span>
                        </h2>
                    </div>

                    {{-- Quiet footer --}}
                    <div class="relative z-10 flex items-center justify-between text-xs text-surface-soft">
                        <span>© {{ date('Y') }} {{ config('app.name') }}</span>
                        <span class="font-medium text-surface-soft/80">Operational Console</span>
                    </div>
                </aside>

                {{-- ----------------------------------------------------
                     Right authentication panel
                ------------------------------------------------------- --}}
                <div class="relative flex h-full flex-col justify-between px-6 py-4 sm:px-10 lg:px-12">
                    {{-- Compact mobile brand + fixed/pinned theme switcher --}}
                    <div class="flex items-center justify-between">
                        <a href="{{ route('home') }}" class="inline-flex items-center gap-2.5 lg:hidden">
                            <span class="grid h-9 w-9 place-items-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-sm font-black text-white shadow-md shadow-brand-500/30">T</span>
                            <span class="text-sm font-bold tracking-tight text-surface-ink">{{ config('app.name') }}</span>
                        </a>

                        <span class="hidden lg:block"></span>

                        <button type="button"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-surface-line/80 bg-surface-card/75 text-surface-soft shadow-sm backdrop-blur transition hover:bg-surface-card hover:text-surface-ink dark:border-white/10 dark:bg-surface-card/60"
                                @click="$store.theme.toggle()"
                                :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                                aria-label="Toggle colour theme">
                            <span x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="17" /></span>
                            <span x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="17" /></span>
                        </button>
                    </div>

                    {{-- Elevated auth card --}}
                    <main class="mx-auto my-auto w-full max-w-[420px] py-2">
                        <div class="auth-card erp-fade-up relative overflow-hidden p-6 sm:p-7">
                            {{ $slot }}
                        </div>
                    </main>

                    {{-- Bottom spacer / mobile copyright --}}
                    <p class="text-center text-xs text-surface-soft lg:invisible">
                        © {{ date('Y') }} {{ config('app.name') }}
                    </p>
                </div>
            </div>
        </div>
    </body>
</html>
