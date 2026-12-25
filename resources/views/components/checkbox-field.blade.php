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
@props(['label' => 'Active', 'name' => 'is_active', 'checked' => true])

<label {{ $attributes->merge(['class' => 'inline-flex cursor-pointer items-center gap-2.5 select-none']) }}>
    <input type="hidden" name="{{ $name }}" value="0">
    <input type="checkbox" name="{{ $name }}" value="1"
           class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
           @checked(old($name, (string) (int) $checked) === '1' || old($name, (int) $checked) === 1)>
    <span class="text-sm font-semibold text-surface-ink">{{ $label }}</span>
</label>

<p class="mt-1 text-xs text-surface-soft">Inactive records stay visible in history but cannot be picked for new documents.</p>
