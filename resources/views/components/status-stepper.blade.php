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
    'steps' => [],
    'current' => '',
])

@php
    $keys = array_keys($steps);
    $currentIndex = array_search($current, $keys, true);
@endphp

<div class="mb-5 rounded-xl border border-surface-line bg-surface-card px-4 py-3">
    <ol class="flex flex-wrap items-center gap-2 text-xs">
        @foreach ($steps as $key => $label)
            @php
                $idx = array_search($key, $keys, true);
                $isDone = $currentIndex !== false && $idx < $currentIndex;
                $isCurrent = $key === $current;
            @endphp
            <li class="flex items-center gap-2">
                <span @class([
                    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-semibold',
                    'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' => $isDone,
                    'bg-brand-500/15 text-brand-700 ring-1 ring-brand-500/40 dark:text-brand-300' => $isCurrent,
                    'bg-surface-muted text-surface-soft' => ! $isDone && ! $isCurrent,
                ])>
                    <span>{{ $idx + 1 }}.</span>
                    <span>{{ $label }}</span>
                </span>
                @if (! $loop->last)
                    <span class="text-surface-soft">→</span>
                @endif
            </li>
        @endforeach
    </ol>
</div>
