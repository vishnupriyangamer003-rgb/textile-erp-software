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
{{-- Deterministic visual barcode bars from a document/package code bytes (Phase 14 pattern). Expects: $code --}}
<div class="bars" aria-label="Barcode {{ $code }}">
    @foreach (str_split((string) $code) as $ch)
        @php($w = (ord($ch) % 3) + 1)
        <span class="bar" style="width: {{ $w * 2 }}px;"></span>
        <span style="width: 2px;"></span>
        <span class="bar" style="width: {{ ((ord($ch) >> 2) % 2) + 1 }}px;"></span>
        <span style="width: 3px;"></span>
    @endforeach
</div>
