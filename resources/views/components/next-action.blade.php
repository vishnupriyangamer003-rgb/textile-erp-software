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
@props([
    'title' => 'What happens next',
    'message',
    'actionLabel' => null,
    'actionUrl' => null,
    'tone' => 'info',
])

@php
    $boxClass = match ($tone) {
        'success' => 'border-emerald-500/30 bg-emerald-500/10 text-emerald-900 dark:text-emerald-100',
        'warning' => 'border-amber-500/30 bg-amber-500/10 text-amber-900 dark:text-amber-100',
        default => 'border-brand-500/30 bg-brand-500/10 text-surface-ink',
    };
@endphp

<div {{ $attributes->merge(['class' => "mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border px-4 py-3 {$boxClass}"]) }}>
    <div class="min-w-0">
        <p class="text-xs font-bold uppercase tracking-wide opacity-80">{{ $title }}</p>
        <p class="mt-0.5 text-sm">{{ $message }}</p>
        {{-- Default slot: glossary <x-help-tip>s and inline notes. Rendered here,
             otherwise the component silently swallows them (defect D1). --}}
        @if (trim((string) $slot) !== '')
            <div class="mt-1 flex flex-wrap items-center gap-1 text-sm">{{ $slot }}</div>
        @endif
    </div>

    @if ($actionLabel && $actionUrl)
        <a href="{{ $actionUrl }}" class="btn-secondary shrink-0 py-1.5 text-xs">{{ $actionLabel }}</a>
    @endif
</div>
