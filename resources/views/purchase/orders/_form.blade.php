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
    $po = $po ?? null;

    $defaultRow = [
        'item_classification' => 'raw_material',
        'product_id' => '',
        'product_variant_id' => '',
        'unit_id' => '',
        'ordered_quantity' => '',
        'expected_date' => '',
        'target_godown_id' => '',
        'target_location_id' => '',
        'target_department_id' => '',
        'specifications' => '',
    ];

    $initialItems = old('items');
    if (! is_array($initialItems) || $initialItems === []) {
        if ($po !== null && $po->items->isNotEmpty()) {
            $initialItems = $po->items->map(fn ($item) => [
                'item_classification' => $item->item_classification,
                'product_id' => (string) $item->product_id,
                'product_variant_id' => $item->product_variant_id ? (string) $item->product_variant_id : '',
                'unit_id' => (string) $item->unit_id,
                'ordered_quantity' => rtrim(rtrim(number_format((float) $item->ordered_quantity, 6, '.', ''), '0'), '.'),
                'expected_date' => $item->expected_date?->toDateString() ?? '',
                'target_godown_id' => $item->target_godown_id ? (string) $item->target_godown_id : '',
                'target_location_id' => $item->target_location_id ? (string) $item->target_location_id : '',
                'target_department_id' => $item->target_department_id ? (string) $item->target_department_id : '',
                'specifications' => $item->specifications ?? '',
            ])->values()->all();
        } else {
            $initialItems = [$defaultRow];
        }
    } else {
        $initialItems = array_values(array_map(fn ($row) => array_merge($defaultRow, is_array($row) ? $row : []), $initialItems));
    }

    $variantsJson = $variants->map(fn ($v) => [
        'id' => (string) $v->id,
        'product_id' => (string) $v->product_id,
        'label' => $v->sku.' — '.$v->name,
    ])->values();

    $locationsJson = $godowns->flatMap(fn ($g) => $g->locations->map(fn ($l) => [
        'id' => (string) $l->id,
        'godown_id' => (string) $g->id,
        'label' => $g->code.' · '.$l->code.' — '.$l->name,
    ]))->values();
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
         rows: @js($initialItems),
         variants: @js($variantsJson),
         locations: @js($locationsJson),
         addRow() {
             this.rows.push({
                 item_classification: 'raw_material',
                 product_id: '',
                 product_variant_id: '',
                 unit_id: '',
                 ordered_quantity: '',
                 expected_date: '',
                 target_godown_id: '',
                 target_location_id: '',
                 target_department_id: '',
                 specifications: '',
             });
         },
         removeRow(index) {
             if (this.rows.length > 1) {
                 this.rows.splice(index, 1);
             }
         },
         variantsFor(productId) {
             if (! productId) return [];
             return this.variants.filter(v => v.product_id === String(productId));
         },
         locationsFor(godownId) {
             if (! godownId) return [];
             return this.locations.filter(l => l.godown_id === String(godownId));
         },
         onProductChange(row) {
             const valid = this.variantsFor(row.product_id).some(v => v.id === String(row.product_variant_id));
             if (! valid) row.product_variant_id = '';
         },
         onGodownChange(row) {
             const valid = this.locationsFor(row.target_godown_id).some(l => l.id === String(row.target_location_id));
             if (! valid) row.target_location_id = '';
         }
     }">

    <x-card title="Order header" subtitle="Quantity-only purchase order — no prices, rates, or tax fields.">
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="field-label" for="supplier_id"><span class="text-rose-500">*</span> Supplier</label>
                <select id="supplier_id" name="supplier_id" required class="field">
                    <option value="">Select a supplier…</option>
                    @foreach ($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $po?->supplier_id) === (string) $supplier->id)>
                            {{ $supplier->code }} — {{ $supplier->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('supplier_id')" class="mt-1" />
            </div>

            <x-text-field label="PO number" name="po_number" :value="$po?->po_number" placeholder="Auto (PO-000001)"
                          hint="Leave blank to auto-generate sequentially." />

            <div>
                <label class="field-label" for="branch_id">Branch</label>
                <select id="branch_id" name="branch_id" class="field">
                    <option value="">Company-wide / no branch</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) old('branch_id', $po?->branch_id) === (string) $branch->id)>
                            {{ $branch->code }} — {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('branch_id')" class="mt-1" />
            </div>

            <x-text-field label="Order date" name="order_date" type="date"
                          :value="old('order_date', $po?->order_date?->toDateString() ?? now()->toDateString())" required />

            <x-text-field label="Expected date" name="expected_date" type="date"
                          :value="old('expected_date', $po?->expected_date?->toDateString())" />

            <x-text-field label="Reference" name="reference" :value="$po?->reference" placeholder="REQ-2026-014" />

            <x-textarea-field label="Notes" name="notes" :value="$po?->notes"
                              placeholder="Delivery instructions or lot requirements" class="sm:col-span-2 lg:col-span-3" />
        </div>
    </x-card>

    <x-card title="Line items" subtitle="Each line carries an item classification, unit, ordered quantity, and optional target storage destination.">
        <x-slot name="actions">
            <button type="button" @click="addRow()" class="btn-secondary">
                <x-icon name="plus" :size="15" /> Add line
            </button>
        </x-slot>

        <div class="space-y-4">
            <template x-for="(row, index) in rows" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-surface-soft"
                              x-text="'Line #' + (index + 1)"></span>
                        <button type="button"
                                x-show="rows.length > 1"
                                @click="removeRow(index)"
                                class="btn-icon-danger"
                                title="Remove line"
                                aria-label="Remove line">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'item-class-' + index"><span class="text-rose-500">*</span> Classification</label>
                            <select :id="'item-class-' + index"
                                    :name="'items[' + index + '][item_classification]'"
                                    x-model="row.item_classification"
                                    required class="field">
                                @foreach ($classifications as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-product-' + index"><span class="text-rose-500">*</span> Product</label>
                            <select :id="'item-product-' + index"
                                    :name="'items[' + index + '][product_id]'"
                                    x-model="row.product_id"
                                    @change="onProductChange(row)"
                                    required class="field">
                                <option value="">Select product…</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->code }} — {{ $product->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-variant-' + index">Variant</label>
                            <select :id="'item-variant-' + index"
                                    :name="'items[' + index + '][product_variant_id]'"
                                    x-model="row.product_variant_id"
                                    class="field">
                                <option value="">Whole product (none)</option>
                                <template x-for="variant in variantsFor(row.product_id)" :key="variant.id">
                                    <option :value="variant.id" x-text="variant.label"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-unit-' + index"><span class="text-rose-500">*</span> Unit</label>
                            <select :id="'item-unit-' + index"
                                    :name="'items[' + index + '][unit_id]'"
                                    x-model="row.unit_id"
                                    required class="field">
                                <option value="">Select unit…</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}">
                                        {{ $unit->code }}{{ $unit->symbol ? ' ('.$unit->symbol.')' : '' }} — {{ $unit->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-qty-' + index"><span class="text-rose-500">*</span> Ordered quantity</label>
                            <input :id="'item-qty-' + index"
                                   :name="'items[' + index + '][ordered_quantity]'"
                                   x-model="row.ordered_quantity"
                                   type="number" step="any" min="0.000001" required
                                   placeholder="100" class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'item-exp-' + index">Line expected date</label>
                            <input :id="'item-exp-' + index"
                                   :name="'items[' + index + '][expected_date]'"
                                   x-model="row.expected_date"
                                   type="date" class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'item-godown-' + index">Target godown</label>
                            <select :id="'item-godown-' + index"
                                    :name="'items[' + index + '][target_godown_id]'"
                                    x-model="row.target_godown_id"
                                    @change="onGodownChange(row)"
                                    class="field">
                                <option value="">Auto-suggest at GRN</option>
                                @foreach ($godowns as $godown)
                                    <option value="{{ $godown->id }}">{{ $godown->code }} — {{ $godown->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-location-' + index">Target location</label>
                            <select :id="'item-location-' + index"
                                    :name="'items[' + index + '][target_location_id]'"
                                    x-model="row.target_location_id"
                                    class="field">
                                <option value="">Godown level (no bin)</option>
                                <template x-for="loc in locationsFor(row.target_godown_id)" :key="loc.id">
                                    <option :value="loc.id" x-text="loc.label"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'item-dept-' + index">Target department</label>
                            <select :id="'item-dept-' + index"
                                    :name="'items[' + index + '][target_department_id]'"
                                    x-model="row.target_department_id"
                                    class="field">
                                <option value="">None</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->code }} — {{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sm:col-span-2 lg:col-span-3">
                            <label class="field-label" :for="'item-spec-' + index">Specifications</label>
                            <input :id="'item-spec-' + index"
                                   :name="'items[' + index + '][specifications]'"
                                   x-model="row.specifications"
                                   type="text" maxlength="500"
                                   placeholder="Count, twist, shade lot or packing note" class="field">
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
            <button type="submit" class="btn-primary">Save purchase order</button>
            <a href="{{ $po ? route('purchase.orders.show', $po) : route('purchase.orders.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</div>
