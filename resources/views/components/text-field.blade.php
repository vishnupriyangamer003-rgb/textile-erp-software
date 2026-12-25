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
@props(['label', 'name', 'type' => 'text', 'value' => null, 'required' => false, 'placeholder' => null, 'hint' => null])

<div {{ $attributes }}>
    <label for="{{ $name }}" class="field-label">
        @if ($required)<span class="text-rose-500">*</span>@endif {{ $label }}
    </label>

    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($name, $value) }}"
        @required($required)
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        class="field"
        autocomplete="off"
    >

    @if ($hint)
        <p class="mt-1 text-xs text-surface-soft">{{ $hint }}</p>
    @endif

    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
