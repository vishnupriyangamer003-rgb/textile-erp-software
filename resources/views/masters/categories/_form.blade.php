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
    $category = $category ?? null;
    $hasChildren = $hasChildren ?? false;
    $selectedType = (string) old('product_type_id', $category?->product_type_id ?? '');
    $selectedParent = (string) old('parent_id', $category?->parent_id ?? '');
@endphp

<x-card title="Category details">
    <div x-data="{
            productTypeId: @js($selectedType),
            syncParents() {
                const select = this.$refs.parentSelect;
                if (! select) return;
                let resetNeeded = false;
                for (const opt of select.options) {
                    if (! opt.value) continue;
                    const matches = ! this.productTypeId || opt.dataset.type === this.productTypeId;
                    opt.hidden = ! matches;
                    opt.disabled = ! matches;
                    if (! matches && opt.selected) resetNeeded = true;
                }
                if (resetNeeded) select.value = '';
            }
        }"
         x-init="syncParents()"
         class="grid gap-5 sm:grid-cols-2">

        <div>
            <label for="product_type_id" class="field-label">
                <span class="text-rose-500">*</span> Product type
            </label>
            @if ($hasChildren)
                <input type="hidden" name="product_type_id" value="{{ $category->product_type_id }}">
                <select id="product_type_id" class="field bg-surface-muted/70" disabled>
                    @foreach ($productTypes as $type)
                        <option value="{{ $type->id }}" @selected($selectedType === (string) $type->id)>
                            {{ $type->name }} ({{ $type->code }})
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-surface-soft">Locked because this category already has sub-categories or products.</p>
            @else
                <select id="product_type_id" name="product_type_id" required class="field"
                        x-model="productTypeId" @change="syncParents()">
                    <option value="">Select a product type…</option>
                    @foreach ($productTypes as $type)
                        <option value="{{ $type->id }}" @selected($selectedType === (string) $type->id)>
                            {{ $type->name }} ({{ $type->code }})
                        </option>
                    @endforeach
                </select>
            @endif
            <x-input-error :messages="$errors->get('product_type_id')" class="mt-1" />
        </div>

        <div>
            <label for="parent_id" class="field-label">Parent category</label>
            <select id="parent_id" name="parent_id" x-ref="parentSelect" class="field">
                <option value="">Top-level (root category)</option>
                @foreach ($parents as $parent)
                    <option value="{{ $parent->id }}"
                            data-type="{{ $parent->product_type_id }}"
                            @selected($selectedParent === (string) $parent->id)>
                        {{ $categoryPaths[$parent->id] ?? $parent->name }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-surface-soft">Optional. Must belong to the same product type (cycles prevented).</p>
            <x-input-error :messages="$errors->get('parent_id')" class="mt-1" />
        </div>

        <x-text-field label="Code" name="code" :value="$category?->code" required placeholder="COTC"
                      hint="Unique inside this company. Stored uppercase." />

        <x-text-field label="Name" name="name" :value="$category?->name" required placeholder="Combed Cotton" />

        <x-textarea-field label="Description" name="description" :value="$category?->description"
                          placeholder="Optional notes for pickers and catalogues" class="sm:col-span-2" />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$category ? $category->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save category</button>
        <a href="{{ route('masters.categories.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
