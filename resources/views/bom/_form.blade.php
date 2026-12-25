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
    $isEdit = isset($version) && $version !== null;
    $v = $version ?? null;

    $defaultMapping = [
        'variable_code' => '',
        'source_type' => 'parent_qty',
        'source_attribute_id' => '',
        'constant_value' => '',
        'unit_id' => '',
    ];

    $defaultSubstitution = [
        'substitute_product_id' => '',
        'substitute_variant_id' => '',
        'priority' => 1,
        'conversion_factor' => '1',
        'unit_id' => '',
        'is_active' => true,
        'notes' => '',
    ];

    $defaultItem = [
        'component_product_id' => '',
        'component_variant_id' => '',
        'quantity_mode' => 'fixed',
        'fixed_quantity' => '',
        'formula_id' => '',
        'formula_version_id' => '',
        'unit_id' => '',
        'wastage_pct' => '0',
        'stage_hint' => '',
        'is_optional' => false,
        'notes' => '',
        'formula_mappings' => [],
        'substitutions' => [],
    ];

    $initialItems = old('items');
    if (! is_array($initialItems) || $initialItems === []) {
        $initialItems = $v
            ? $v->items->map(fn ($item) => [
                'component_product_id' => (string) $item->component_product_id,
                'component_variant_id' => $item->component_variant_id ? (string) $item->component_variant_id : '',
                'quantity_mode' => $item->quantity_mode,
                'fixed_quantity' => $item->fixed_quantity !== null ? (string) $item->fixed_quantity : '',
                'formula_id' => $item->formula_id ? (string) $item->formula_id : '',
                'formula_version_id' => $item->formula_version_id ? (string) $item->formula_version_id : '',
                'unit_id' => (string) $item->unit_id,
                'wastage_pct' => (string) $item->wastage_pct,
                'stage_hint' => $item->stage_hint ?? '',
                'is_optional' => (bool) $item->is_optional,
                'notes' => $item->notes ?? '',
                'formula_mappings' => $item->formulaMappings->map(fn ($mapping) => [
                    'variable_code' => $mapping->variable_code,
                    'source_type' => $mapping->source_type,
                    'source_attribute_id' => $mapping->source_attribute_id ? (string) $mapping->source_attribute_id : '',
                    'constant_value' => $mapping->constant_value ?? '',
                    'unit_id' => $mapping->unit_id ? (string) $mapping->unit_id : '',
                ])->values()->all(),
                'substitutions' => $item->substitutions->map(fn ($sub) => [
                    'substitute_product_id' => (string) $sub->substitute_product_id,
                    'substitute_variant_id' => $sub->substitute_variant_id ? (string) $sub->substitute_variant_id : '',
                    'priority' => (string) $sub->priority,
                    'conversion_factor' => (string) $sub->conversion_factor,
                    'unit_id' => (string) $sub->unit_id,
                    'is_active' => (bool) $sub->is_active,
                    'notes' => $sub->notes ?? '',
                ])->values()->all(),
            ])->values()->all()
            : [$defaultItem];
    } else {
        $initialItems = array_values(array_map(function ($row) use ($defaultItem) {
            $row = array_merge($defaultItem, is_array($row) ? $row : []);
            $row['formula_mappings'] = array_values($row['formula_mappings'] ?? []);
            $row['substitutions'] = array_values($row['substitutions'] ?? []);

            return $row;
        }, $initialItems));
    }

    $variantsJson = $variants->map(fn ($variant) => [
        'id' => (string) $variant->id,
        'product_id' => (string) $variant->product_id,
        'label' => $variant->sku.' — '.$variant->name,
    ])->values();

    $formulaVersionsJson = $formulaVersions->map(fn ($version) => [
        'id' => (string) $version->id,
        'formula_id' => (string) $version->formula_id,
        'label' => 'v'.$version->version_no.' · '.$version->status,
    ])->values();
@endphp

@if ($errors->any())
    <ul class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
        @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
@endif

<div class="space-y-6"
     x-data="{
         items: @js($initialItems),
         variants: @js($variantsJson),
         formulaVersions: @js($formulaVersionsJson),
         addItem() { this.items.push(@js($defaultItem)); },
         removeItem(i) { if (this.items.length > 1) this.items.splice(i, 1); },
         variantsFor(productId) {
             if (! productId) return [];
             return this.variants.filter(v => v.product_id === String(productId));
         },
         formulaVersionsFor(formulaId) {
             if (! formulaId) return [];
             return this.formulaVersions.filter(v => v.formula_id === String(formulaId));
         },
         addMapping(index) { this.items[index].formula_mappings.push(@js($defaultMapping)); },
         removeMapping(index, mIndex) { this.items[index].formula_mappings.splice(mIndex, 1); },
         addSubstitution(index) { this.items[index].substitutions.push(@js($defaultSubstitution)); },
         removeSubstitution(index, sIndex) { this.items[index].substitutions.splice(sIndex, 1); },
         onProductChange(row) {
             const valid = this.variantsFor(row.component_product_id).some(v => v.id === String(row.component_variant_id));
             if (! valid) row.component_variant_id = '';
         }
     }">

    @unless ($isEdit)
        <x-card title="BOM header" subtitle="A BOM is built for one product (optionally one variant) and produced in the yield unit.">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-text-field label="Code" name="code" :value="old('code')" required placeholder="BOM-SHRT1" hint="Uppercase, unique per company." />
                <x-text-field label="Name" name="name" required placeholder="Classic shirt BOM" />

                <div>
                    <label class="field-label" for="product_id"><span class="text-rose-500">*</span> Finished product</label>
                    <select id="product_id" name="product_id" required class="field">
                        <option value="">Select product…</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>
                                {{ $product->code }} — {{ $product->name }}
                            </option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('product_id')" class="mt-1" />
                </div>

                <div>
                    <label class="field-label" for="branch_id">Branch</label>
                    <select id="branch_id" name="branch_id" class="field">
                        <option value="">Company-wide</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>
                                {{ $branch->code }} — {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <x-text-field label="Description" name="description" placeholder="What this BOM produces" class="lg:col-span-2" />
            </div>
        </x-card>
    @endunless

    <x-card title="Version" subtitle="Base quantity is the produced quantity the component lines refer to.">
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <x-text-field label="Base quantity" name="base_quantity" type="number" required
                          :value="old('base_quantity', $v?->base_quantity ?? 1)" hint="e.g. 1 pc, or 100 m of fabric." />

            <div>
                <label class="field-label" for="yield_unit_id"><span class="text-rose-500">*</span> Yield unit</label>
                <select id="yield_unit_id" name="yield_unit_id" required class="field">
                    <option value="">Select unit…</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit->id }}" @selected((string) old('yield_unit_id', $v?->yield_unit_id) === (string) $unit->id)>
                            {{ $unit->code }} — {{ $unit->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('yield_unit_id')" class="mt-1" />
            </div>

            <x-text-field label="Effective from" name="effective_from" type="date" :value="old('effective_from', $v?->effective_from?->toDateString())" />
            <x-text-field label="Effective to" name="effective_to" type="date" :value="old('effective_to', $v?->effective_to?->toDateString())" />

            <x-text-field label="Change notes" name="change_notes" :value="old('change_notes', $v?->change_notes)" class="lg:col-span-4" />
        </div>
    </x-card>

    <x-card title="Component lines" subtitle="Fixed quantity, or formula-driven with variable mappings and optional substitutions.">
        <x-slot name="actions">
            <button type="button" @click="addItem()" class="btn-secondary">
                <x-icon name="plus" :size="15" /> Add component
            </button>
        </x-slot>

        <div class="space-y-5">
            <template x-for="(row, index) in items" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-surface-soft" x-text="'Component #' + (index + 1)"></span>
                        <button type="button" x-show="items.length > 1" @click="removeItem(index)"
                                class="btn-icon-danger" title="Remove component" aria-label="Remove component">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'item-product-' + index">Component product *</label>
                            <select :id="'item-product-' + index" :name="'items[' + index + '][component_product_id]'"
                                    x-model="row.component_product_id" @change="onProductChange(row)" required class="field">
                                <option value="">Select product…</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->code }} — {{ $product->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-variant-' + index">Variant</label>
                            <select :id="'item-variant-' + index" :name="'items[' + index + '][component_variant_id]'"
                                    x-model="row.component_variant_id" class="field">
                                <option value="">Whole product</option>
                                <template x-for="variant in variantsFor(row.component_product_id)" :key="variant.id">
                                    <option :value="variant.id" x-text="variant.label"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-mode-' + index">Quantity mode</label>
                            <select :id="'item-mode-' + index" :name="'items[' + index + '][quantity_mode]'"
                                    x-model="row.quantity_mode" class="field">
                                @foreach ($quantityModes as $mode)
                                    <option value="{{ $mode }}">{{ ucfirst($mode) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-unit-' + index">Unit *</label>
                            <select :id="'item-unit-' + index" :name="'items[' + index + '][unit_id]'"
                                    x-model="row.unit_id" required class="field">
                                <option value="">Select unit…</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <template x-if="row.quantity_mode === 'fixed'">
                            <div>
                                <label class="field-label" :for="'item-fixed-' + index">Fixed quantity *</label>
                                <input :id="'item-fixed-' + index" :name="'items[' + index + '][fixed_quantity]'"
                                       x-model="row.fixed_quantity" type="number" step="any" min="0" class="field">
                            </div>
                        </template>

                        <template x-if="row.quantity_mode === 'formula'">
                            <div>
                                <label class="field-label" :for="'item-formula-' + index">Formula *</label>
                                <select :id="'item-formula-' + index" :name="'items[' + index + '][formula_id]'"
                                        x-model="row.formula_id" class="field">
                                    <option value="">Select formula…</option>
                                    @foreach ($formulas as $formula)
                                        <option value="{{ $formula->id }}">{{ $formula->code }} — {{ $formula->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </template>

                        <template x-if="row.quantity_mode === 'formula'">
                            <div>
                                <label class="field-label" :for="'item-fv-' + index">Pinned version</label>
                                <select :id="'item-fv-' + index" :name="'items[' + index + '][formula_version_id]'"
                                        x-model="row.formula_version_id" class="field">
                                    <option value="">Active version at explode time</option>
                                    <template x-for="fv in formulaVersionsFor(row.formula_id)" :key="fv.id">
                                        <option :value="fv.id" x-text="fv.label"></option>
                                    </template>
                                </select>
                            </div>
                        </template>

                        <div>
                            <label class="field-label" :for="'item-wastage-' + index">Wastage %</label>
                            <input :id="'item-wastage-' + index" :name="'items[' + index + '][wastage_pct]'"
                                   x-model="row.wastage_pct" type="number" step="any" min="0" max="1000" class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'item-stage-' + index">Stage hint</label>
                            <input :id="'item-stage-' + index" :name="'items[' + index + '][stage_hint]'"
                                   x-model="row.stage_hint" type="text" placeholder="Weaving / Dyeing" class="field">
                        </div>

                        <div class="sm:col-span-2 lg:col-span-2">
                            <label class="field-label" :for="'item-notes-' + index">Notes</label>
                            <input :id="'item-notes-' + index" :name="'items[' + index + '][notes]'"
                                   x-model="row.notes" type="text" class="field">
                        </div>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-4 text-sm">
                        <input type="hidden" :name="'items[' + index + '][is_optional]'" :value="row.is_optional ? 1 : 0">
                        <label class="inline-flex items-center gap-2">
                            <input type="checkbox" x-model="row.is_optional" class="rounded border-surface-line">
                            Optional component
                        </label>
                    </div>

                    <template x-if="row.quantity_mode === 'formula'">
                        <div class="mt-4 rounded-lg border border-dashed border-surface-line p-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-surface-soft">Formula variable mappings</span>
                                <button type="button" @click="addMapping(index)" class="btn-secondary py-1 text-xs">Add mapping</button>
                            </div>

                            <p class="mb-2 text-xs text-surface-soft">
                                Each formula variable is fed from the parent quantity, a constant, or a product attribute.
                            </p>

                            <template x-for="(mapping, mIndex) in row.formula_mappings" :key="mIndex">
                                <div class="mb-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-5">
                                    <input :name="'items[' + index + '][formula_mappings][' + mIndex + '][variable_code]'"
                                           x-model="mapping.variable_code" type="text" required placeholder="variable code" class="field font-mono text-xs">
                                    <select :name="'items[' + index + '][formula_mappings][' + mIndex + '][source_type]'"
                                            x-model="mapping.source_type" class="field text-xs">
                                        @foreach ($mappingSources as $source)
                                            <option value="{{ $source }}">{{ ucwords(str_replace('_', ' ', $source)) }}</option>
                                        @endforeach
                                    </select>
                                    <select :name="'items[' + index + '][formula_mappings][' + mIndex + '][source_attribute_id]'"
                                            x-model="mapping.source_attribute_id" class="field text-xs">
                                        <option value="">Attribute (if sourced)</option>
                                        @foreach ($attributes as $attribute)
                                            <option value="{{ $attribute->id }}">{{ $attribute->code }} — {{ $attribute->name }}</option>
                                        @endforeach
                                    </select>
                                    <input :name="'items[' + index + '][formula_mappings][' + mIndex + '][constant_value]'"
                                           x-model="mapping.constant_value" type="text" placeholder="constant value" class="field text-xs">
                                    <div class="flex gap-2">
                                        <select :name="'items[' + index + '][formula_mappings][' + mIndex + '][unit_id]'"
                                                x-model="mapping.unit_id" class="field text-xs">
                                            <option value="">No unit</option>
                                            @foreach ($units as $unit)
                                                <option value="{{ $unit->id }}">{{ $unit->code }}</option>
                                            @endforeach
                                        </select>
                                        <button type="button" @click="removeMapping(index, mIndex)" class="btn-icon-danger" title="Remove mapping" aria-label="Remove mapping">
                                            <x-icon name="trash" :size="14" />
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    <div class="mt-4 rounded-lg border border-dashed border-surface-line p-3">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-surface-soft">Substitutions</span>
                            <button type="button" @click="addSubstitution(index)" class="btn-secondary py-1 text-xs">Add substitute</button>
                        </div>

                        <template x-for="(sub, sIndex) in row.substitutions" :key="sIndex">
                            <div class="mb-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                                <select :name="'items[' + index + '][substitutions][' + sIndex + '][substitute_product_id]'"
                                        x-model="sub.substitute_product_id" required class="field text-xs">
                                    <option value="">Substitute product…</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}">{{ $product->code }} — {{ $product->name }}</option>
                                    @endforeach
                                </select>
                                <input :name="'items[' + index + '][substitutions][' + sIndex + '][priority]'"
                                       x-model="sub.priority" type="number" min="1" placeholder="priority" class="field text-xs">
                                <input :name="'items[' + index + '][substitutions][' + sIndex + '][conversion_factor]'"
                                       x-model="sub.conversion_factor" type="number" step="any" min="0.000001" placeholder="factor" class="field text-xs">
                                <select :name="'items[' + index + '][substitutions][' + sIndex + '][unit_id]'"
                                        x-model="sub.unit_id" required class="field text-xs">
                                    <option value="">Unit…</option>
                                    @foreach ($units as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->code }}</option>
                                    @endforeach
                                </select>
                                <input :name="'items[' + index + '][substitutions][' + sIndex + '][notes]'"
                                       x-model="sub.notes" type="text" placeholder="note" class="field text-xs">
                                <div class="flex items-center gap-2">
                                    <input type="hidden" :name="'items[' + index + '][substitutions][' + sIndex + '][is_active]'" :value="sub.is_active ? 1 : 0">
                                    <label class="inline-flex items-center gap-1 text-xs">
                                        <input type="checkbox" x-model="sub.is_active" class="rounded border-surface-line"> Active
                                    </label>
                                    <button type="button" @click="removeSubstitution(index, sIndex)" class="btn-icon-danger" title="Remove substitute" aria-label="Remove substitute">
                                        <x-icon name="trash" :size="14" />
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
            <button type="submit" class="btn-primary">{{ $isEdit ? 'Save draft' : 'Save BOM' }}</button>
            <a href="{{ $isEdit ? route('bom.show', ['bom' => $bom, 'version' => $v->id]) : route('bom.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</div>
