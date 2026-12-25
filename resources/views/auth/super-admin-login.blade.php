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
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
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

    @include('partials.protection-config')
    @vite(['resources/css/app.css', 'resources/css/superadmin.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 font-sans text-white antialiased selection:bg-[#6e7bf2]/40">
<div x-data class="relative flex min-h-screen items-center justify-center overflow-x-hidden px-4 py-10">

    {{-- Full-bleed attached background image with static dark wash --}}
    <img src="{{ asset('assets/superadmin-bg.jpg') }}"
         alt=""
         class="pointer-events-none fixed inset-0 h-full w-full scale-105 object-cover"
         aria-hidden="true" />
    <div class="pointer-events-none fixed inset-0 bg-slate-950/60 backdrop-blur-[2px]" aria-hidden="true"></div>

    {{-- Top-right theme toggle --}}
    <div class="fixed right-5 top-5 z-30">
        <button type="button"
                class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full border border-white/15 bg-black/35 text-white/80 backdrop-blur-md transition hover:bg-black/55 hover:text-white"
                @click="$store.theme.toggle()"
                :title="$store.theme.mode === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                aria-label="Toggle colour theme">
            <span class="pointer-events-none" x-show="$store.theme.mode === 'light'"><x-icon name="moon" :size="17" /></span>
            <span class="pointer-events-none" x-show="$store.theme.mode === 'dark'" x-cloak><x-icon name="sun" :size="17" /></span>
        </button>
    </div>

    {{-- Centered Frosted Glass Card (Storix template) --}}
    <main class="sa-glass-card relative z-20 w-full max-w-[420px] rounded-3xl border border-white/15 bg-black/45 px-7 py-9 text-center shadow-[0_28px_70px_-15px_rgba(0,0,0,0.75)] backdrop-blur-2xl sm:px-9 sm:py-10">

        {{-- Brand Logo + Name --}}
        <div class="inline-flex items-center justify-center gap-2.5">
            <img src="{{ asset('assets/developer-logo.png') }}"
                 alt="Developer Logo"
                 width="32"
                 height="32"
                 class="h-8 w-8 rounded-lg border border-amber-400/35 bg-[#121212] object-cover shadow" />
            <span class="text-base font-bold tracking-tight text-[#818cf8]">{{ config('app.name') }}</span>
        </div>

        <h1 class="mt-4 text-3xl font-extrabold tracking-tight text-white">
            Developer Sign In
        </h1>
        <p class="mt-1.5 text-xs text-slate-300/85">
            Platform control center for {{ config('app.name') }}
        </p>

        <form method="POST" action="{{ route('superadmin.login.store') }}"
              class="mt-7 space-y-3.5 text-left"
              x-data="{
                  signingIn: false,
                  showPassword: false,
                  challengeToken: @js($loginChallenge['token'] ?? ''),
                  remaining: {{ (int) ($loginChallenge['ttl'] ?? 180) }},
                  expired: false,
                  refreshing: false,
                  timerId: null,
                  init() {
                      this.startTimer();
                  },
                  startTimer() {
                      clearInterval(this.timerId);
                      this.expired = this.remaining <= 0;
                      this.timerId = setInterval(() => {
                          if (this.remaining > 0) {
                              this.remaining--;
                          }
                          if (this.remaining <= 0) {
                              clearInterval(this.timerId);
                              this.refreshChallenge();
                          }
                      }, 1000);
                  },
                  formatTime(sec) {
                      const m = Math.floor(sec / 60);
                      const s = sec % 60;
                      return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                  },
                  async refreshChallenge() {
                      if (this.refreshing) return;
                      this.refreshing = true;
                      try {
                          const res = await fetch(@js(route('login.challenge', ['portal' => 'superadmin'])), {
                              headers: { 'Accept': 'application/json' }
                          });
                          if (! res.ok) throw new Error('Refresh failed');
                          const data = await res.json();
                          this.challengeToken = data.token;
                          this.remaining = Number(data.ttl || 180);
                          this.expired = false;
                          this.startTimer();
                      } catch {
                          this.expired = true;
                      } finally {
                          this.refreshing = false;
                      }
                  }
              }"
              @submit="if (expired) { $event.preventDefault(); return; } signingIn = true">
            @csrf
            <input type="hidden" name="_challenge_token" x-bind:value="challengeToken">

            @if (! empty($activeMillUser))
                <div class="rounded-2xl border border-amber-400/35 bg-amber-500/15 px-4 py-2.5 text-xs text-amber-100">
                    Currently signed in as <strong>{{ $activeMillUser->name }}</strong>. Submitting below switches to Developer Super-Admin.
                </div>
            @endif

            <div>
                <label for="sa_email" class="sr-only">Developer Username or Email</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-slate-300/80">
                        <x-icon name="user" :size="16" />
                    </span>
                    <input id="sa_email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username"
                           placeholder="superadmin or root"
                           class="sa-glass-input w-full rounded-full border border-white/15 bg-white/[0.07] py-3 ps-11 pe-4 text-sm text-white placeholder-slate-400 transition focus:border-[#6e7bf2] focus:bg-white/[0.12] focus:outline-none focus:ring-2 focus:ring-[#6e7bf2]/30">
                </div>
                <x-input-error :messages="$errors->get('email')" class="mt-1.5 ps-3" />
            </div>

            <div>
                <label for="sa_password" class="sr-only">Password</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-slate-300/80">
                        <x-icon name="lock" :size="16" />
                    </span>
                    <input id="sa_password" name="password"
                           x-bind:type="showPassword ? 'text' : 'password'"
                           required autocomplete="current-password"
                           placeholder="Password"
                           class="sa-glass-input w-full rounded-full border border-white/15 bg-white/[0.07] py-3 ps-11 pe-11 text-sm text-white placeholder-slate-400 transition focus:border-[#6e7bf2] focus:bg-white/[0.12] focus:outline-none focus:ring-2 focus:ring-[#6e7bf2]/30">
                    <button type="button"
                            @click="showPassword = ! showPassword"
                            aria-label="Toggle password visibility"
                            class="absolute inset-y-0 right-2.5 my-auto flex h-8 w-8 items-center justify-center rounded-full text-slate-300/80 hover:bg-white/10 hover:text-white">
                        <span x-show="! showPassword"><x-icon name="eye" :size="16" /></span>
                        <span x-show="showPassword" x-cloak><x-icon name="eye-off" :size="16" /></span>
                    </button>
                </div>
                <x-input-error :messages="$errors->get('password')" class="mt-1.5 ps-3" />
            </div>

            {{-- Super-Admin Security Timer Only (no CAPTCHA) --}}
            <div class="flex items-center justify-between rounded-full border border-white/15 bg-white/[0.06] px-4 py-2 text-xs">
                <span class="text-slate-300">Security Window</span>
                <div class="flex items-center gap-2">
                    <span class="font-mono font-semibold"
                          :class="expired ? 'text-rose-300' : (remaining <= 30 ? 'text-amber-300' : 'text-indigo-200')"
                          x-text="expired ? 'Timed out' : formatTime(remaining)"></span>
                    <button type="button"
                            @click="refreshChallenge()"
                            :disabled="refreshing"
                            class="rounded-full border border-white/20 bg-white/10 px-2.5 py-0.5 text-[11px] font-semibold text-white hover:bg-white/20">
                        <span x-text="refreshing ? '…' : 'Refresh'">Refresh</span>
                    </button>
                </div>
            </div>
            <p x-show="expired" x-cloak class="px-2 text-[11px] text-rose-300">
                Sign-in window timed out. Click Refresh to issue a new timer.
            </p>

            <div class="pt-1">
                <button type="submit"
                        x-bind:disabled="signingIn || expired"
                        class="sa-glass-btn inline-flex w-full items-center justify-center gap-2 rounded-full bg-[#6e7bf2] px-5 py-3 text-sm font-semibold text-white shadow-lg shadow-[#6e7bf2]/30 transition hover:bg-[#5b69ea]">
                    <span class="inline-flex items-center gap-2" x-show="! signingIn">
                        <span>Enter Control Plane</span>
                    </span>
                    <span class="inline-flex items-center gap-2" x-show="signingIn" x-cloak>
                        <img src="{{ asset('assets/gif/spinner-light.gif') }}" alt="" width="16" height="16" class="h-4 w-4" />
                        <span>Authenticating…</span>
                    </span>
                </button>
            </div>
        </form>

        @if (app()->isLocal())
            @php
                $rootPass = filled(env('ROOT_PASSWORD')) ? (string) env('ROOT_PASSWORD') : 'password';
            @endphp
            <div class="mt-5 flex flex-wrap items-center justify-center gap-2 text-xs"
                 x-data="{
                     fillSuper(u, p) {
                         document.getElementById('sa_email').value = u;
                         document.getElementById('sa_password').value = p;
                     }
                 }">
                <button type="button" @click="fillSuper('superadmin', 'password')"
                        class="rounded-full border border-white/15 bg-white/[0.06] px-3 py-1 font-mono text-[11px] text-slate-200 transition hover:bg-white/15">
                    Fill superadmin
                </button>
                <button type="button" @click="fillSuper('root', @js($rootPass))"
                        class="rounded-full border border-white/15 bg-white/[0.06] px-3 py-1 font-mono text-[11px] text-slate-200 transition hover:bg-white/15">
                    Fill root
                </button>
            </div>
        @endif

        <p class="mt-6 text-xs text-slate-300/80">
            Company user?
            <a href="{{ route('login') }}" class="font-semibold text-white underline-offset-4 hover:underline">
                Mill Sign in
            </a>
        </p>
    </main>
</div>
</body>
</html>
