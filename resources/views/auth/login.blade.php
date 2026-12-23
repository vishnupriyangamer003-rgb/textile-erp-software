<x-guest-layout>
    @php
        // Phase 29 — branded sign-in copy: tenant headline/subtext/logo from
        // the company theme row, falling back to today's default wording when
        // unset. All values are escaped on output; the logo URL only ever
        // resolves for a stored branding/{companyId}/… image path.
        $loginTheme = erp_theme();
        $loginBranding = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)->forCompany(erp_theme_company_id())['branding'] ?? [];
        $loginLogoUrl = erp_branding_image_url($loginTheme['login_logo_path'] ?? null);
        $loginHeadline = $loginTheme['login_headline'] ?? null;
        $loginSubtext = $loginTheme['login_subtext'] ?? null;
        $tenantName = $loginBranding['display_name'] ?? null;
    @endphp

    {{-- Page heading --}}
    <div class="mb-3">
        @if ($loginLogoUrl)
            <img src="{{ $loginLogoUrl }}"
                 alt="{{ ($tenantName ?: config('app.name')).' logo' }}"
                 class="mb-2 h-10 w-auto"
                 decoding="async">
        @endif

        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-brand-600 dark:text-brand-400">
            Sign in
            @if ($tenantName)
                <span class="font-medium normal-case tracking-normal text-surface-soft">· {{ $tenantName }}</span>
            @endif
        </p>
        <h1 class="mt-0.5 text-xl font-bold tracking-tight text-surface-ink sm:text-2xl">
            {{ $loginHeadline ?? 'Welcome back' }}
        </h1>
        <p class="mt-0.5 text-xs text-surface-soft sm:text-sm">
            {{ $loginSubtext ?? 'Enter your username or email to access your workspace.' }}
        </p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-3" :status="session('status')" />

    @if (session('error') || $errors->any())
        <div role="alert"
             class="mb-2.5 flex items-start gap-2 rounded-xl border border-rose-500/35 bg-rose-500/10 px-3 py-2 text-xs font-medium text-rose-700 dark:text-rose-300">
            <svg class="mt-0.5 h-4 w-4 shrink-0 text-rose-600 dark:text-rose-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <div class="min-w-0 flex-1 space-y-0.5">
                @if (session('error'))
                    <p>{{ session('error') }}</p>
                @endif
                @foreach ($errors->all() as $err)
                    <p>{{ $err }}</p>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Public showcase banner (DEMO_MODE=true only — see agent/DEPLOYMENT.md §7) --}}
    @if (config('demo.enabled'))
        <div class="mb-4 rounded-xl border border-amber-300/60 bg-amber-50 p-3.5 text-xs text-amber-900 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <div class="flex items-center justify-between gap-2">
                <span class="text-sm font-bold text-amber-900 dark:text-amber-100">TextileERP — Live Portfolio Demo</span>
                <span class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide bg-amber-500/20 text-amber-900 dark:text-amber-100">
                    {{ config('demo.release_version') }}
                </span>
            </div>
            <p class="mt-1.5 leading-relaxed">
                A multi-company textile mill ERP — purchasing, quality, production, WIP, sales and
                reporting, shown here with fictional demo data for recruiters and clients. This is
                a showcase, not a production system — no real mill, supplier or customer data is used.
            </p>
            <p class="mt-1.5 leading-relaxed">
                Hosted on a free tier, so the first load after idle time may take up to ~30 seconds
                to wake up.
            </p>
            @if (config('demo.portfolio_url'))
                <p class="mt-1.5">
                    <a href="{{ config('demo.portfolio_url') }}" class="font-semibold underline hover:no-underline" target="_blank" rel="noopener">
                        View the rest of my portfolio →
                    </a>
                </p>
            @endif
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}"
          class="space-y-2.5"
          x-data="{
              signingIn: false,
              showPassword: false,
              challengeToken: @js($loginChallenge['token'] ?? ''),
              remaining: {{ (int) ($loginChallenge['ttl'] ?? 180) }},
              expired: false,
              refreshing: false,
              captchaSvg: @js($captcha['svg'] ?? ''),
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
                      const res = await fetch(@js(route('login.challenge', ['portal' => 'company'])), {
                          headers: { 'Accept': 'application/json' }
                      });
                      if (! res.ok) throw new Error('Refresh failed');
                      const data = await res.json();
                      this.challengeToken = data.token;
                      this.remaining = Number(data.ttl || 180);
                      if (data.captcha_svg) {
                          this.captchaSvg = data.captcha_svg;
                      }
                      const ans = document.getElementById('captcha_answer');
                      if (ans) ans.value = '';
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

        <!-- Username or Email Address -->
        <div>
            <x-input-label for="email" :value="__('Username or email')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="user" :size="17" />
                </span>
                <x-text-input id="email"
                              class="block w-full py-2 ps-10 pe-3.5 text-sm"
                              type="text"
                              name="email"
                              :value="old('email')"
                              required
                              autofocus
                              autocomplete="username"
                              placeholder="username or name@company.com" />
            </div>
        </div>

        <!-- Password -->
        <div>
            <div class="flex items-center justify-between gap-2">
                <x-input-label for="password" :value="__('Password')" />
                @if (Route::has('password.request'))
                    <a class="text-xs font-medium text-brand-600 transition hover:text-brand-700 focus:outline-none focus:underline dark:text-brand-400 dark:hover:text-brand-300"
                       href="{{ route('password.request') }}">
                        {{ __('Forgot your password?') }}
                    </a>
                @endif
            </div>

            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="lock" :size="17" />
                </span>
                <x-text-input id="password"
                              class="block w-full py-2 ps-10 pe-11 text-sm"
                              x-bind:type="showPassword ? 'text' : 'password'"
                              name="password"
                              required
                              autocomplete="current-password"
                              placeholder="Enter your password" />
                <button type="button"
                        class="absolute inset-y-0 right-1.5 my-auto flex h-8 w-8 items-center justify-center rounded-md text-surface-soft transition hover:bg-surface-muted hover:text-surface-ink focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/50"
                        @click="showPassword = ! showPassword"
                        x-bind:aria-pressed="showPassword.toString()"
                        x-bind:aria-label="showPassword ? 'Hide password' : 'Show password'">
                    <span x-show="! showPassword"><x-icon name="eye" :size="17" /></span>
                    <span x-show="showPassword" x-cloak><x-icon name="eye-off" :size="17" /></span>
                </button>
            </div>
        </div>

        <!-- Remember Me (Phase 26.3 — hidden once the company turned it off) -->
        @if ($rememberAllowed ?? true)
            <div class="flex items-center justify-between">
                <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                    <input id="remember_me"
                           type="checkbox"
                           class="h-4 w-4 rounded border-surface-line bg-surface-card text-brand-600 shadow-sm focus:ring-brand-500/40"
                           name="remember">
                    <span class="text-sm text-surface-soft">{{ __('Remember me') }}</span>
                </label>
            </div>
        @endif

        <!-- Logical Security Check (Company CAPTCHA) + Security Timer -->
        <div class="rounded-xl border border-surface-line bg-surface-base/60 p-2.5 space-y-2">
            <div class="flex items-center justify-between gap-2 text-xs">
                <span class="font-semibold text-surface-ink">Security Check &amp; Timer</span>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-mono text-[11px] font-semibold"
                          :class="expired
                              ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400'
                              : (remaining <= 30 ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-brand-500/10 text-brand-700 dark:text-brand-300')">
                        <span x-text="expired ? 'Timed out' : formatTime(remaining)"></span>
                    </span>
                    <button type="button"
                            @click="refreshChallenge()"
                            :disabled="refreshing"
                            class="rounded-md border border-surface-line bg-surface-card px-2 py-0.5 text-[11px] font-semibold text-surface-ink transition hover:border-brand-500 hover:text-brand-600">
                        <span x-text="refreshing ? '…' : 'Refresh'">Refresh</span>
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-2.5">
                <div class="shrink-0 overflow-hidden rounded-lg border border-surface-line bg-slate-900" x-html="captchaSvg"></div>
                <div class="min-w-0 flex-1">
                    <label for="captcha_answer" class="sr-only">Security check answer</label>
                    <x-text-input id="captcha_answer"
                                  class="block w-full py-2 px-3 text-sm font-mono"
                                  type="text"
                                  inputmode="numeric"
                                  name="captcha_answer"
                                  required
                                  autocomplete="off"
                                  placeholder="Answer" />
                </div>
            </div>

            <p x-show="expired" x-cloak class="text-[11px] font-medium text-rose-600 dark:text-rose-400">
                Sign-in window timed out (idle or network lag). Click Refresh to get a new timer and check.
            </p>
        </div>

        <!-- Submit -->
        <div class="pt-1">
            <button type="submit"
                    class="btn-primary w-full py-2.5 text-sm font-semibold shadow-md shadow-brand-600/20"
                    x-bind:disabled="signingIn || expired">
                <span class="inline-flex items-center gap-2" x-show="! signingIn">
                    <span>{{ __('Log in') }}</span>
                    <x-icon name="arrow-right" :size="16" />
                </span>
                <span class="inline-flex items-center gap-2" x-show="signingIn" x-cloak aria-live="polite">
                    <img src="{{ asset('assets/gif/spinner-light.gif') }}" alt="" width="16" height="16"
                         class="h-4 w-4" decoding="async" />
                    <span>Signing in…</span>
                </span>
            </button>
        </div>
    </form>

    @if (app()->isLocal() || config('demo.enabled'))
        @php
            $demoAccounts = [
                ['label' => 'Company Admin', 'badge' => 'admin', 'user' => 'admin', 'pass' => 'password', 'tone' => 'bg-violet-500/10 text-violet-700 dark:text-violet-300'],
                ['label' => 'Mill Manager', 'badge' => 'manager', 'user' => 'manager', 'pass' => 'password', 'tone' => 'bg-teal-500/10 text-teal-700 dark:text-teal-300'],
                ['label' => 'Line Operator', 'badge' => 'operator', 'user' => 'operator', 'pass' => 'password', 'tone' => 'bg-amber-500/10 text-amber-700 dark:text-amber-300'],
                ['label' => 'Viewer (Read-Only)', 'badge' => 'viewer', 'user' => 'viewer', 'pass' => 'password', 'tone' => 'bg-surface-muted text-surface-soft'],
            ];
        @endphp

        <div class="mt-3 rounded-xl border border-surface-line bg-surface-base/70 p-2.5 text-xs"
             x-data="{
                 fillLogin(u, p) {
                     const e = document.getElementById('email');
                     const pw = document.getElementById('password');
                     if (e) e.value = u;
                     if (pw) pw.value = p;
                 }
             }">
            <div class="mb-2 flex items-center justify-between">
                <span class="font-bold uppercase tracking-wider text-surface-soft">
                    {{ config('demo.enabled') ? 'Demo Logins' : 'Mill Logins (Local Dev)' }}
                </span>
                <span class="text-[10px] text-surface-soft">1-click fill</span>
            </div>

            <div class="grid gap-1.5 sm:grid-cols-2">
                @foreach ($demoAccounts as $acc)
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-surface-line/70 bg-surface-card px-2.5 py-1.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1">
                                <span class="truncate font-semibold text-surface-ink">{{ $acc['label'] }}</span>
                                <span class="shrink-0 rounded px-1 py-0.5 text-[9px] font-semibold {{ $acc['tone'] }}">{{ $acc['badge'] }}</span>
                            </div>
                            <div class="truncate text-[10px] text-surface-soft">
                                <code class="font-mono text-surface-ink">{{ $acc['user'] }}</code> / <code class="font-mono text-surface-ink">{{ $acc['pass'] }}</code>
                            </div>
                        </div>
                        <button type="button"
                                @click="fillLogin(@js($acc['user']), @js($acc['pass']))"
                                class="shrink-0 rounded-md border border-surface-line bg-surface-muted px-2 py-1 text-[11px] font-semibold text-surface-ink transition hover:border-brand-500 hover:text-brand-600 dark:hover:text-brand-400">
                            Fill
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</x-guest-layout>
