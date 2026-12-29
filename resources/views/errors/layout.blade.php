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
    $code = $code ?? '500';
    $title = $title ?? 'System Notice';
    $headline = $headline ?? 'Something went wrong';
    $message = $message ?? 'An unexpected condition occurred. Please try again or return to the dashboard.';
    $tone = $tone ?? 'brand';
    $homeUrl = auth()->check() ? url('/dashboard') : url('/');
    $homeLabel = auth()->check() ? 'Back to Dashboard' : 'Go to Sign In';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $code }} · {{ $title }} · {{ config('app.name', 'TextileERP') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet">
    <script>
        (() => {
            const stored = localStorage.getItem('erp-theme');
            const dark = stored ? stored === 'dark' : window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        })();
    </script>
    @include('partials.protection-config')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-surface-canvas font-sans text-surface-ink antialiased">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-12">
        <div class="w-full max-w-lg rounded-2xl border border-surface-line bg-surface-card p-8 shadow-pop">
            <div class="flex items-center justify-between gap-4 border-b border-surface-line pb-5">
                <div class="flex items-center gap-3">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-brand-600 text-sm font-extrabold text-white shadow-sm">
                        T
                    </span>
                    <div>
                        <p class="text-sm font-bold text-surface-ink">{{ config('app.name', 'TextileERP') }}</p>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-surface-soft">System Response</p>
                    </div>
                </div>
                <span @class([
                    'inline-flex items-center rounded-full px-3 py-1 font-mono text-xs font-bold',
                    'bg-rose-500/15 text-rose-700 dark:text-rose-300' => $tone === 'danger',
                    'bg-amber-500/15 text-amber-700 dark:text-amber-300' => $tone === 'warning',
                    'bg-brand-600/15 text-brand-700 dark:text-brand-300' => $tone === 'brand',
                ])>
                    HTTP {{ $code }}
                </span>
            </div>

            <div class="py-6">
                <p class="text-4xl font-extrabold tracking-tight text-surface-ink">{{ $code }}</p>
                <h1 class="mt-2 text-xl font-bold text-surface-ink">{{ $headline }}</h1>
                <p class="mt-2 text-sm leading-relaxed text-surface-soft">{{ $message }}</p>

                @if (!empty($hint))
                    <div class="mt-4 rounded-xl border border-surface-line bg-surface-muted/50 px-4 py-3 text-xs text-surface-soft">
                        {{ $hint }}
                    </div>
                @endif
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-surface-line pt-5">
                <button type="button" onclick="window.history.back()" class="btn-secondary">
                    Go Back
                </button>
                <a href="{{ $homeUrl }}" class="btn-primary">
                    {{ $homeLabel }}
                </a>
            </div>
        </div>

        <p class="mt-6 text-center text-xs text-surface-soft">
            {{ config('app.name', 'TextileERP') }} · Operational Mill Platform
        </p>
    </div>
</body>
</html>
