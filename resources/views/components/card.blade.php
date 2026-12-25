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
@props(['title' => null, 'subtitle' => null, 'pad' => true])

<section {{ $attributes->merge(['class' => 'erp-card']) }}>
    @if ($title || isset($actions))
        <header class="erp-section-title m-0 flex items-center justify-between gap-3 border-b border-surface-line px-5 py-4">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="text-sm font-bold uppercase tracking-wider text-surface-soft">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <p class="mt-1 text-sm text-surface-soft">{{ $subtitle }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex shrink-0 items-center gap-2">
                    {{ $actions }}
                </div>
            @endisset
        </header>
    @endif

    <div @class(['p-5' => $pad, 'p-0' => ! $pad])>
        {{ $slot }}
    </div>
</section>
