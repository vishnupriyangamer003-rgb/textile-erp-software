<x-guest-layout>
    {{-- Page heading --}}
    <div class="mb-5">
        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-brand-600 dark:text-brand-400">
            Sign in
        </p>
        <h1 class="mt-1 text-2xl font-bold tracking-tight text-surface-ink">
            Welcome back
        </h1>
        <p class="mt-1 text-sm text-surface-soft">
            Enter your username or email to access your workspace.
        </p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}"
          class="space-y-4"
          x-data="{ signingIn: false, showPassword: false }"
          @submit="signingIn = true">
        @csrf

        <!-- Username or Email Address -->
        <div>
            <x-input-label for="email" :value="__('Username or email')" />
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-surface-soft">
                    <x-icon name="user" :size="17" />
                </span>
                <x-text-input id="email"
                              class="block w-full py-2.5 ps-10 pe-3.5 text-sm"
                              type="text"
                              name="email"
                              :value="old('email')"
                              required
                              autofocus
                              autocomplete="username"
                              placeholder="username or name@company.com" />
            </div>
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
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
                              class="block w-full py-2.5 ps-10 pe-11 text-sm"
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

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="flex items-center justify-between">
            <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                <input id="remember_me"
                       type="checkbox"
                       class="h-4 w-4 rounded border-surface-line bg-surface-card text-brand-600 shadow-sm focus:ring-brand-500/40"
                       name="remember">
                <span class="text-sm text-surface-soft">{{ __('Remember me') }}</span>
            </label>
        </div>

        <!-- Submit -->
        <div class="pt-1">
            <button type="submit"
                    class="btn-primary w-full py-2.5 text-sm font-semibold shadow-md shadow-brand-600/20"
                    x-bind:disabled="signingIn">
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

    @if (app()->isLocal())
        @php
            $rootPass = filled(env('ROOT_PASSWORD')) ? (string) env('ROOT_PASSWORD') : 'password';
            $demoAccounts = [
                ['label' => 'Super-Admin (Root)', 'badge' => 'super-admin', 'user' => 'root', 'pass' => $rootPass, 'tone' => 'bg-brand-600/10 text-brand-700 dark:text-brand-300'],
                ['label' => 'Mill Manager', 'badge' => 'manager', 'user' => 'manager@textileerp.test', 'pass' => 'password', 'tone' => 'bg-teal-500/10 text-teal-700 dark:text-teal-300'],
                ['label' => 'Line Operator', 'badge' => 'operator', 'user' => 'operator@textileerp.test', 'pass' => 'password', 'tone' => 'bg-amber-500/10 text-amber-700 dark:text-amber-300'],
                ['label' => 'Viewer (Read-Only)', 'badge' => 'viewer', 'user' => 'viewer@textileerp.test', 'pass' => 'password', 'tone' => 'bg-surface-muted text-surface-soft'],
            ];
        @endphp

        <div class="mt-4 rounded-xl border border-surface-line bg-surface-base/70 p-3 text-xs"
             x-data="{
                 fillLogin(u, p) {
                     const e = document.getElementById('email');
                     const pw = document.getElementById('password');
                     if (e) e.value = u;
                     if (pw) pw.value = p;
                 }
             }">
            <div class="mb-2 flex items-center justify-between">
                <span class="font-bold uppercase tracking-wider text-surface-soft">Quick Access Logins (Local Dev)</span>
                <span class="text-[10px] text-surface-soft">1-click fill</span>
            </div>

            <div class="space-y-1.5">
                @foreach ($demoAccounts as $acc)
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-surface-line/70 bg-surface-card px-2.5 py-1.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="font-semibold text-surface-ink">{{ $acc['label'] }}</span>
                                <span class="rounded px-1.5 py-0.5 text-[10px] font-semibold {{ $acc['tone'] }}">{{ $acc['badge'] }}</span>
                            </div>
                            <div class="truncate text-[11px] text-surface-soft">
                                User: <code class="font-mono text-surface-ink">{{ $acc['user'] }}</code> ·
                                Pass: <code class="font-mono text-surface-ink">{{ $acc['pass'] }}</code>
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
