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
@props(['label' => 'Total', 'value' => '0', 'hint' => null, 'accent' => 'brand', 'icon' => null, 'tone' => 'neutral'])

<div {{ $attributes->merge(['class' => 'kpi']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-surface-soft">{{ $label }}</p>
            <p class="mt-2 text-2xl font-extrabold tracking-tight text-surface-ink"
               @if (is_numeric($value)) data-countup="{{ $value }}" @endif>{{ $value }}</p>
        </div>

        @if ($icon)
            <span @class([
                'grid h-10 w-10 place-items-center rounded-lg',
                'bg-brand-500/10 text-brand-600 dark:text-brand-300' => $accent === 'brand',
                'bg-teal-500/10 text-teal-600 dark:text-teal-300' => $accent === 'inventory',
                'bg-amber-500/10 text-amber-600 dark:text-amber-300' => $accent === 'production',
                'bg-rose-500/10 text-rose-600 dark:text-rose-300' => $accent === 'sales',
                'bg-cyan-500/10 text-cyan-600 dark:text-cyan-300' => $accent === 'quality',
            ])>
                <x-icon :name="$icon" :size="20" />
            </span>
        @endif
    </div>

    @if ($hint)
        <p class="mt-3 flex items-center gap-2 text-xs text-surface-soft">
            @if ($tone !== 'neutral')
                <span @class([
                    'pill',
                    'pill-success' => $tone === 'success',
                    'pill-warning' => $tone === 'warning',
                    'pill-danger' => $tone === 'danger',
                    'pill-info' => $tone === 'info',
                ])">{{ $hint }}</span>
            @else
                {{ $hint }}
            @endif
        </p>
    @endif
</div>
