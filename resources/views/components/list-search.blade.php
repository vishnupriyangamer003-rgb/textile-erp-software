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
    'term' => '',
    'placeholder' => 'Search…',
    'label' => 'Search',
    'keep' => [],
])

{{--
    Server-side search box for list screens (Phase 33.6).

    `term` is the current `q` value, `keep` carries any other query filters
    (e.g. ['status' => $status]) so submitting the search does not lose them,
    and Clear drops `q` only.
--}}
<form method="get" class="mb-4 flex flex-wrap items-center gap-2">
    @foreach ($keep as $name => $value)
        @if ((string) $value !== '')
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endif
    @endforeach

    <input type="search"
           name="q"
           value="{{ $term }}"
           placeholder="{{ $placeholder }}"
           class="field max-w-xs py-1.5"
           aria-label="{{ $label }}">

    <button type="submit" class="btn-secondary">Search</button>

    @if ((string) $term !== '')
        <a href="{{ request()->fullUrlWithQuery(['q' => null]) }}" class="btn-secondary">Clear</a>
    @endif
</form>
