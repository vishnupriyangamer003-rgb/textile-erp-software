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
@props(['label', 'name', 'value' => null, 'rows' => 3, 'placeholder' => null])

<div {{ $attributes }}>
    <label for="{{ $name }}" class="field-label">{{ $label }}</label>

    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}"
              placeholder="{{ $placeholder }}" class="field">{{ old($name, $value) }}</textarea>

    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
