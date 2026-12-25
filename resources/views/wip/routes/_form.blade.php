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
    /**
     * Shared create/edit form for a production route (PLAN Phase 10, doc 12.1).
     *
     * `applies_to` is the clarity rule made visible: the four scope selects
     * are all present, and the FormRequest requires the one that matches the
     * chosen tier and drops the others before saving — so the resolution
     * ladder (variant → product → type → process → default → all) only ever
     * sees relevant criteria.
     */
    $action = $productionRoute->exists
        ? route('wip.routes.update', $productionRoute)
        : route('wip.routes.store');
@endphp

<form method="post" action="{{ $action }}" class="space-y-5">
    @csrf
    @if ($productionRoute->exists)
        @method('PUT')
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <x-text-field label="Code" name="code" required placeholder="POP-ROUT"
                      value="{{ old('code', $productionRoute->code) }}"
                      hint="Uppercase, unique per company." />
        <x-text-field label="Name" name="name" required placeholder="Poplin route"
                      value="{{ old('name', $productionRoute->name) }}" />
    </div>

    <div>
        <label for="description" class="field-label">Description</label>
        <textarea id="description" name="description" rows="2"
                  class="field" placeholder="What this route is for">{{ old('description', $productionRoute->description) }}</textarea>
        <x-input-error :messages="$errors->get('description')" class="mt-1" />
    </div>

    <x-select-field label="Applies to" name="applies_to" required
                    :options="[
                        \App\Models\ProductionRoute::APPLIES_VARIANT => 'A specific variant',
                        \App\Models\ProductionRoute::APPLIES_PRODUCT => 'A specific product',
                        \App\Models\ProductionRoute::APPLIES_PRODUCT_TYPE => 'A product type',
                        \App\Models\ProductionRoute::APPLIES_PROCESS => 'A process department',
                        \App\Models\ProductionRoute::APPLIES_ALL => 'Everything (catch-all)',
                    ]"
                    :value="old('applies_to', $productionRoute->applies_to ?? \App\Models\ProductionRoute::APPLIES_ALL)"
                    placeholder="Choose…" />

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="product_type_id" class="field-label">Product type</label>
            <select id="product_type_id" name="product_type_id" class="field">
                <option value="">Any type</option>
                @foreach ($productTypes as $type)
                    <option value="{{ $type->id }}" @selected((string) old('product_type_id', $productionRoute->product_type_id) === (string) $type->id)>
                        {{ $type->code }} — {{ $type->name }}
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('product_type_id')" class="mt-1" />
        </div>

        <div>
            <label for="product_id" class="field-label">Product</label>
            <select id="product_id" name="product_id" class="field">
                <option value="">Any product</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) old('product_id', $productionRoute->product_id) === (string) $product->id)>
                        {{ $product->code }} — {{ $product->name }}
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('product_id')" class="mt-1" />
        </div>

        <div>
            <label for="product_variant_id" class="field-label">Variant</label>
            <select id="product_variant_id" name="product_variant_id" class="field">
                <option value="">Any variant</option>
                @foreach ($variants as $variant)
                    <option value="{{ $variant->id }}" @selected((string) old('product_variant_id', $productionRoute->product_variant_id) === (string) $variant->id)>
                        {{ $variant->sku }} — {{ $variant->name }}
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('product_variant_id')" class="mt-1" />
        </div>

        <div>
            <label for="department_id" class="field-label">Process department</label>
            <select id="department_id" name="department_id" class="field">
                <option value="">Any department</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected((string) old('department_id', $productionRoute->department_id) === (string) $department->id)>
                        {{ $department->code }} — {{ $department->name }}
                    </option>
                @endforeach
            </select>
            <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-6">
        <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
            <input type="hidden" name="is_default" value="0">
            <input type="checkbox" name="is_default" value="1"
                   class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                   @checked(old('is_default', (string) (int) ($productionRoute->is_default ?? false)) === '1')>
            <span class="text-sm font-semibold text-surface-ink">Default route for this company</span>
        </label>

        <x-checkbox-field label="Active" name="is_active"
                          :checked="(bool) old('is_active', $productionRoute->is_active ?? true)" />
    </div>

    <div class="flex items-center gap-3">
        <button type="submit" class="btn-primary">
            {{ $productionRoute->exists ? 'Save route' : 'Create route' }}
        </button>
        <a href="{{ $productionRoute->exists ? route('wip.routes.show', $productionRoute) : route('wip.routes.index') }}"
           class="btn-secondary">Cancel</a>
    </div>
</form>
