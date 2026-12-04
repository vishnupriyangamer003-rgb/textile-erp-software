@props(['value'])

<label {{ $attributes->merge(['class' => 'block font-medium text-sm text-surface-ink']) }}>
    {{ $value ?? $slot }}
</label>
