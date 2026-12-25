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
@php
    $attribute = $attribute ?? null;
    $hasValues = $hasValues ?? false;
    $optionsText = old('options_text', $optionsText ?? '');
    $selectedType = old('data_type', $attribute?->data_type ?? 'text');

    $typeLabels = [
        'text' => 'Text',
        'number' => 'Whole number (integer)',
        'decimal' => 'Decimal',
        'measurement' => 'Measurement (non-negative + unit hint)',
        'dropdown' => 'Dropdown (single option)',
        'multiselect' => 'Multiselect (multiple options)',
        'bool' => 'Boolean (Yes / No)',
        'date' => 'Date (YYYY-MM-DD)',
    ];

    $optionErrors = collect($errors->messages())
        ->filter(fn (array $messages, string $key): bool => $key === 'options' || $key === 'options_text' || str_starts_with($key, 'options.'))
        ->flatten()
        ->all();
@endphp

<x-card title="Attribute details">
    <div x-data="{
            dataType: @js($selectedType),
            usesOptions() {
                return this.dataType === 'dropdown' || this.dataType === 'multiselect';
            }
        }">

        <div class="grid gap-5 sm:grid-cols-2">
            <x-text-field label="Code" name="code" :value="$attribute?->code" required placeholder="COLOUR"
                          hint="Unique inside this company. Stored uppercase." />

            <x-text-field label="Name" name="name" :value="$attribute?->name" required placeholder="Colour" />

            <div>
                <label for="data_type" class="field-label">
                    <span class="text-rose-500">*</span> Data type
                </label>
                @if ($hasValues)
                    <input type="hidden" name="data_type" value="{{ $attribute->data_type }}">
                    <select id="data_type" class="field bg-surface-muted/70" disabled>
                        @foreach ($typeLabels as $typeKey => $label)
                            <option value="{{ $typeKey }}" @selected($selectedType === $typeKey)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-surface-soft">Locked because products already store values for this attribute.</p>
                @else
                    <select id="data_type" name="data_type" required class="field" x-model="dataType">
                        @foreach ($typeLabels as $typeKey => $label)
                            <option value="{{ $typeKey }}" @selected($selectedType === $typeKey)>{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
                <x-input-error :messages="$errors->get('data_type')" class="mt-1" />
            </div>

            <x-text-field label="Unit hint" name="unit_hint" :value="$attribute?->unit_hint" placeholder="cm, g/m²"
                          hint="Optional display label for numeric / measurement fields." />

            <x-textarea-field label="Description" name="description" :value="$attribute?->description"
                              placeholder="Optional guidance for operators entering product specifications" class="sm:col-span-2" />
        </div>

        <div class="mt-6 border-t border-surface-line pt-5" x-show="usesOptions()" x-cloak>
            <label for="options_text" class="field-label">
                Allowed options <span class="text-xs font-normal text-surface-soft">(required for dropdown / multiselect)</span>
            </label>
            <textarea id="options_text" name="options_text" rows="5"
                      placeholder="Red | R&#10;Dark Blue | DB&#10;White | W"
                      class="field font-mono text-xs">{{ $optionsText }}</textarea>
            <p class="mt-1 text-xs text-surface-soft">
                One option per line. Optionally append <code>| CODE</code> (e.g. <code>Dark Blue | DB</code>) to set the SKU token used by the variant generator.
            </p>
            <x-input-error :messages="$optionErrors" class="mt-1" />
        </div>

        <div class="mt-6 grid gap-4 border-t border-surface-line pt-5 sm:grid-cols-3">
            <div>
                <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                    <input type="hidden" name="is_variant" value="0">
                    <input type="checkbox" name="is_variant" value="1"
                           class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                           @checked(old('is_variant', (string) (int) ($attribute?->is_variant ?? false)) === '1' || old('is_variant', (int) ($attribute?->is_variant ?? false)) === 1)>
                    <span class="text-sm font-semibold text-surface-ink">Variant axis</span>
                </label>
                <p class="mt-1 text-xs text-surface-soft">Option-based attributes only (combines into product variants).</p>
                <x-input-error :messages="$errors->get('is_variant')" class="mt-1" />
            </div>

            <div>
                <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                    <input type="hidden" name="is_required" value="0">
                    <input type="checkbox" name="is_required" value="1"
                           class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                           @checked(old('is_required', (string) (int) ($attribute?->is_required ?? false)) === '1' || old('is_required', (int) ($attribute?->is_required ?? false)) === 1)>
                    <span class="text-sm font-semibold text-surface-ink">Required</span>
                </label>
                <p class="mt-1 text-xs text-surface-soft">Must be filled when saving any product.</p>
            </div>

            <div>
                <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                    <input type="hidden" name="is_filterable" value="0">
                    <input type="checkbox" name="is_filterable" value="1"
                           class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                           @checked(old('is_filterable', (string) (int) ($attribute?->is_filterable ?? false)) === '1' || old('is_filterable', (int) ($attribute?->is_filterable ?? false)) === 1)>
                    <span class="text-sm font-semibold text-surface-ink">Filterable</span>
                </label>
                <p class="mt-1 text-xs text-surface-soft">Exposes a filter control on the Products list.</p>
            </div>
        </div>

        <div class="mt-6 border-t border-surface-line pt-5">
            <x-checkbox-field label="Active" name="is_active" :checked="$attribute ? $attribute->is_active : true" />
        </div>

        <div class="mt-6 flex items-center gap-2">
            <button type="submit" class="btn-primary">Save attribute</button>
            <a href="{{ route('masters.attributes.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </div>
</x-card>
