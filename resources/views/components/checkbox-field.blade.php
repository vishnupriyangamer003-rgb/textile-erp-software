@props(['label' => 'Active', 'name' => 'is_active', 'checked' => true])

<label {{ $attributes->merge(['class' => 'inline-flex cursor-pointer items-center gap-2.5 select-none']) }}>
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="1"
           class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
           @checked(old($name, (string) (int) $checked) === '1' || old($name, (int) $checked) === 1)>
    <span class="text-sm font-semibold text-surface-ink">{{ $label }}</span>
</label>

<p class="mt-1 text-xs text-surface-soft">Inactive records stay visible in history but cannot be picked for new documents.</p>
