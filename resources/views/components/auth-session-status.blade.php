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
@props(['status'])

@if ($status)
    {{-- Success flash. The tick animation is decorative, so it is alt-less and
         the message stays readable if the GIF never loads. --}}
    <div {{ $attributes->merge(['class' => 'flex items-center gap-2.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2.5 text-sm font-medium text-emerald-700 dark:text-emerald-300']) }}>
        <img src="{{ asset('assets/gif/check.gif') }}" alt="" width="20" height="20"
             class="h-5 w-5 shrink-0" decoding="async" />
        <span>{{ $status }}</span>
    </div>
@endif
