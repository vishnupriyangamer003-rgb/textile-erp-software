@props(['label', 'name', 'value' => null, 'rows' => 3, 'placeholder' => null])

<div {{ $attributes }}>
    <label for="{{ $name }}" class="field-label">{{ $label }}</label>

    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}"
              placeholder="{{ $placeholder }}" class="field">{{ old($name, $value) }}</textarea>

    <x-input-error :messages="$errors->get($name)" class="mt-1" />
</div>
