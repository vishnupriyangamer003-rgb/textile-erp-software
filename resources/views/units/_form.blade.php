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
@php($unit = $unit ?? null)

<x-card title="Unit details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-text-field label="Code" name="code" :value="$unit?->code" required placeholder="KG"
                      hint="Unique across the whole installation — never per company." />

        <x-text-field label="Name" name="name" :value="$unit?->name" required placeholder="Kilogram" />

        <x-text-field label="Symbol" name="symbol" :value="$unit?->symbol" placeholder="kg"
                      hint="Shown next to quantities throughout the app." />

        <div>
            <label class="input-label" for="unit_category_id">Category <span class="text-rose-500">*</span></label>
            <select id="unit_category_id" name="unit_category_id" class="field" required>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('unit_category_id', $unit?->unit_category_id) === (string) $category->id)>
                        {{ $category->name }}{{ $category->is_convertible ? '' : ' (package type — not converted)' }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-surface-soft">The category decides which conversions are possible.</p>
        </div>
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$unit ? $unit->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save unit</button>
        <a href="{{ route('units.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
