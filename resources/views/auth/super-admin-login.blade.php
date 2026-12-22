<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Developer Super-Admin · {{ config('app.name') }}</title>

    @vite(['resources/css/app.css', 'resources/css/superadmin.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 font-sans text-slate-100 antialiased selection:bg-cyan-500/30">
<div class="relative flex min-h-screen flex-col items-center justify-center overflow-hidden px-4 py-6">
    {{-- Tech circuit / telemetry backdrop --}}
    <div class="pointer-events-none absolute inset-0 opacity-30"
         style="background-image: radial-gradient(circle at 20% 20%, rgba(34,211,238,0.22), transparent 45%), radial-gradient(circle at 80% 80%, rgba(99,102,241,0.25), transparent 45%), linear-gradient(to right, rgba(148,163,184,0.08) 1px, transparent 1px), linear-gradient(to bottom, rgba(148,163,184,0.08) 1px, transparent 1px); background-size: auto, auto, 36px 36px, 36px 36px;"></div>

    <div class="relative z-10 grid w-full max-w-4xl overflow-hidden rounded-2xl border border-cyan-500/25 bg-slate-900/85 shadow-2xl backdrop-blur-xl lg:grid-cols-[1.05fr_1fr]">
        {{-- Left: Tech animation & platform telemetry --}}
        <div class="relative flex flex-col justify-between border-b border-slate-800 bg-slate-950/70 p-6 lg:border-b-0 lg:border-r lg:p-8">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <span class="grid h-9 w-9 place-items-center rounded-lg bg-gradient-to-br from-cyan-500 to-indigo-600 text-sm font-black text-white shadow-lg shadow-cyan-500/25">X</span>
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
                <div class="relative flex h-44 w-44 items-center justify-center">
                    <div class="sa-orbit-ring pointer-events-none absolute inset-1" aria-hidden="true"></div>
                    <div class="sa-orbit-ring-reverse pointer-events-none absolute inset-4" aria-hidden="true"></div>
                    <lottie-player
                        src="{{ asset('assets/lottie/orbit.json') }}"
                        background="transparent"
                        speed="1"
                        style="width: 168px; height: 168px;"
                        loop
                        autoplay>
                    </lottie-player>
                    <img src="{{ asset('assets/gif/weave.gif') }}"
                         alt="Active core loop"
                         width="44"
                         height="44"
                         class="pointer-events-none absolute h-11 w-11 rounded-full border border-[#e9f96b]/60 bg-slate-900/90 p-1 shadow-lg shadow-cyan-500/20" />
                </div>

                <h2 class="mt-2 text-lg font-bold tracking-tight text-white">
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
