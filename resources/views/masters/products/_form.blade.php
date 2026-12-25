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
    $product = $product ?? null;
    $inactiveValues = $inactiveValues ?? collect();
    $selectedType = (string) old('product_type_id', $product?->product_type_id ?? '');
    $selectedCategory = (string) old('category_id', $product?->category_id ?? '');
    $selectedDefaultGodown = (string) old('default_godown_id', $product?->default_godown_id ?? '');
    $selectedDefaultLocation = (string) old('default_location_id', $product?->default_location_id ?? '');
    $godowns = $godowns ?? collect();
@endphp

<div class="space-y-6">
    <x-card title="Product details">
        <div x-data="{
                productTypeId: @js($selectedType),
                syncCategories() {
                    const select = this.$refs.categorySelect;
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
             x-init="syncCategories()"
             class="grid gap-5 sm:grid-cols-2">

            <div>
                <label for="product_type_id" class="field-label">
                    <span class="text-rose-500">*</span> Product type
                </label>
                <select id="product_type_id" name="product_type_id" required class="field"
                        x-model="productTypeId" @change="syncCategories()">
                    <option value="">Select a product type…</option>
                    @foreach ($productTypes as $type)
                        <option value="{{ $type->id }}" @selected($selectedType === (string) $type->id)>
                            {{ $type->name }} ({{ $type->code }})
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('product_type_id')" class="mt-1" />
            </div>

            @php
                $requireCategory = $productControls['require_category'] ?? false;
                $requireBarcode = $productControls['require_barcode'] ?? false;
                $skuPrefix = $productControls['sku_prefix'] ?? null;
            @endphp
            <div>
                <label for="category_id" class="field-label">
                    @if ($requireCategory)<span class="text-rose-500">*</span>@endif Category
                </label>
                <select id="category_id" name="category_id" x-ref="categorySelect" class="field" {{ $requireCategory ? 'required' : '' }}>
                    <option value="">No category</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}"
                                data-type="{{ $category->product_type_id }}"
                                @selected($selectedCategory === (string) $category->id)>
                            {{ $categoryPaths[$category->id] ?? $category->name }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-surface-soft">Filtered to categories under the selected product type.</p>
                <x-input-error :messages="$errors->get('category_id')" class="mt-1" />
            </div>

            <x-text-field label="Code" name="code" :value="$product?->code ?? $skuPrefix" required placeholder="{{ $skuPrefix ? $skuPrefix.'001' : 'POP1' }}"
                          hint="{{ $skuPrefix ? 'Must start with '.$skuPrefix.'. Used as SKU prefix for variants.' : 'Unique inside this company. Used as SKU prefix for variants.' }}" />

            <x-text-field label="Barcode" name="barcode" :value="$product?->barcode" :required="$requireBarcode" placeholder="8901234567890"
                          hint="{{ $requireBarcode ? 'Required by Platform Support. Unique inside this company.' : 'Optional. Unique inside this company.' }}" />

            <x-text-field label="Name" name="name" :value="$product?->name" required placeholder="Cotton Poplin"
                          class="sm:col-span-2" />

            <x-textarea-field label="Description" name="description" :value="$product?->description"
                              placeholder="Combed 40s cotton poplin, reactive dyed" class="sm:col-span-2" />

            <div class="sm:col-span-2 grid gap-5 sm:grid-cols-2"
                 x-data="{
                     defaultGodownId: @js($selectedDefaultGodown),
                     syncDefaultLocations() {
                         const select = this.$refs.defaultLocationSelect;
                         if (! select) return;
                         let resetNeeded = false;
                         for (const opt of select.options) {
                             if (! opt.value) continue;
                             const matches = ! this.defaultGodownId || opt.dataset.godown === this.defaultGodownId;
                             opt.hidden = ! matches;
                             opt.disabled = ! matches;
                             if (! matches && opt.selected) resetNeeded = true;
                         }
                         if (resetNeeded) select.value = '';
                     }
                 }"
                 x-init="syncDefaultLocations()">
                <div>
                    <label for="default_godown_id" class="field-label">Default destination godown</label>
                    <select id="default_godown_id" name="default_godown_id" class="field"
                            x-model="defaultGodownId" @change="syncDefaultLocations()">
                        <option value="">— Use classification/company default —</option>
                        @foreach ($godowns as $godown)
                            <option value="{{ $godown->id }}" @selected($selectedDefaultGodown === (string) $godown->id)>
                                {{ $godown->code }} — {{ $godown->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-surface-soft">Optional. Suggested during GRN putaway when PO line has no target.</p>
                    <x-input-error :messages="$errors->get('default_godown_id')" class="mt-1" />
                </div>

                <div>
                    <label for="default_location_id" class="field-label">Default destination location</label>
                    <select id="default_location_id" name="default_location_id" x-ref="defaultLocationSelect" class="field">
                        <option value="">Godown level (no specific bin)</option>
                        @foreach ($godowns as $godown)
                            @foreach ($godown->locations as $location)
                                <option value="{{ $location->id }}"
                                        data-godown="{{ $godown->id }}"
                                        @selected($selectedDefaultLocation === (string) $location->id)>
                                    {{ $godown->code }} · {{ $location->code }} — {{ $location->name }}
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-surface-soft">Optional bin/rack inside the default godown.</p>
                    <x-input-error :messages="$errors->get('default_location_id')" class="mt-1" />
                </div>
            </div>
        </div>

        <div class="mt-6 border-t border-surface-line pt-5">
            <x-checkbox-field label="Active" name="is_active" :checked="$product ? $product->is_active : true" />
        </div>
    </x-card>

    <x-card title="Typed attributes" subtitle="Values are validated against each attribute's declared data type.">
        @if ($attributes->isEmpty())
            <p class="text-sm text-surface-soft">
                No active attributes configured yet.
                <a href="{{ route('masters.attributes.create') }}"
                   data-modal-form
                   data-modal-title="New attribute"
                   class="font-semibold text-brand-600 hover:underline">Create an attribute</a>
                to capture GSM, Width, Colour, Size or custom specifications.
            </p>
        @else
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach ($attributes as $attr)
                    @php
                        $stored = $values->get($attr->id);
                        $fieldId = 'attr_'.$attr->code;
                        $fieldName = "attributes[{$attr->code}]";
                        $errorKey = 'attributes.'.$attr->code;
                        $rawValue = old($errorKey, $stored?->value);
                    @endphp

                    <div @class(['sm:col-span-2' => $attr->data_type === 'multiselect'])>
                        <label for="{{ $fieldId }}" class="field-label">
                            @if ($attr->is_required)<span class="text-rose-500">*</span>@endif
                            {{ $attr->name }}
                            <span class="ms-1 font-mono text-[11px] font-normal text-surface-soft">
                                {{ $attr->data_type }}{{ $attr->unit_hint ? ' · '.$attr->unit_hint : '' }}
                            </span>
                        </label>

                        @if ($attr->data_type === 'dropdown')
                            <select id="{{ $fieldId }}" name="{{ $fieldName }}" class="field">
                                <option value="">— Select —</option>
                                @foreach ($attr->options as $option)
                                    <option value="{{ $option->value }}" @selected((string) $rawValue === (string) $option->value)>
                                        {{ $option->value }}
                                    </option>
                                @endforeach
                            </select>
                        @elseif ($attr->data_type === 'multiselect')
                            @php
                                $selectedList = array_map(
                                    'strval',
                                    (array) old($errorKey, $stored?->decodedValue() ?? []),
                                );
                            @endphp
                            <div class="flex flex-wrap gap-3 rounded-lg border border-surface-line bg-surface-muted/40 p-3">
                                @foreach ($attr->options as $option)
                                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm">
                                        <input type="checkbox" name="{{ $fieldName }}[]" value="{{ $option->value }}"
                                               class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                                               @checked(in_array((string) $option->value, $selectedList, true))>
                                        <span>{{ $option->value }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @elseif ($attr->data_type === 'bool')
                            @php($boolValue = (string) old($errorKey, $stored?->value ?? ''))
                            <select id="{{ $fieldId }}" name="{{ $fieldName }}" class="field">
                                <option value="">— Not set —</option>
                                <option value="1" @selected($boolValue === '1')>Yes</option>
                                <option value="0" @selected($boolValue === '0')>No</option>
                            </select>
                        @elseif ($attr->data_type === 'date')
                            <input id="{{ $fieldId }}" type="date" name="{{ $fieldName }}" value="{{ $rawValue }}" class="field">
                        @elseif ($attr->isNumeric())
                            <input id="{{ $fieldId }}"
                                   type="number"
                                   step="{{ $attr->data_type === 'number' ? '1' : 'any' }}"
                                   @if ($attr->data_type === 'measurement') min="0" @endif
                                   name="{{ $fieldName }}"
                                   value="{{ $rawValue }}"
                                   class="field">
                        @else
                            <input id="{{ $fieldId }}" type="text" name="{{ $fieldName }}" value="{{ $rawValue }}" class="field">
                        @endif

                        @if ($attr->description)
                            <p class="mt-1 text-xs text-surface-soft">{{ $attr->description }}</p>
                        @endif

                        <x-input-error :messages="$errors->get($errorKey)" class="mt-1" />
                    </div>
                @endforeach
            </div>
        @endif

        @if ($productControls['allow_custom_products'] ?? true)
            <x-custom-fields entity-type="products" :entity-id="$product?->id" />
        @endif

        @if ($inactiveValues->isNotEmpty())
            <div class="mt-6 rounded-lg border border-surface-line bg-surface-muted/50 p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-surface-soft">Historical inactive attribute values (preserved)</p>
                <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                    @foreach ($inactiveValues as $archived)
                        <div>
                            <dt class="font-semibold text-surface-soft">{{ $archived->attribute?->name }}</dt>
                            <dd class="font-mono text-xs text-surface-ink">{{ $archived->value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endif

        <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
            <button type="submit" class="btn-primary">Save product</button>
            <a href="{{ route('masters.products.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</div>
