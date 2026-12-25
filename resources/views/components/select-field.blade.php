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
@props(['label', 'name', 'options' => [], 'value' => null, 'required' => false, 'placeholder' => null])

{{-- $options: [value => label]; $value is the currently selected key. --}}
<div {{ $attributes }}>
    <label for="{{ $name }}" class="field-label">
        @if ($required)<span class="text-rose-500">*</span>@endif {{ $label }}
    </label>

    <select id="{{ $name }}" name="{{ $name }}" @required($required) class="field">
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>
                {{ $text }}
            </option>
        @endforeach
    </select>

    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
