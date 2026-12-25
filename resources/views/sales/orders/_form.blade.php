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
    $so = $so ?? null;
    $isEdit = $so !== null;

    $defaultRow = [
        'product_id' => '',
        'product_variant_id' => '',
        'unit_id' => '',
        'ordered_quantity' => '',
        'requested_delivery_date' => '',
        'instructions' => '',
    ];

    $initialItems = old('items');
    if (! is_array($initialItems) || $initialItems === []) {
        if ($so !== null && $so->items->isNotEmpty()) {
            $initialItems = $so->items->map(fn ($item) => [
                'product_id' => (string) $item->product_id,
                'product_variant_id' => $item->product_variant_id ? (string) $item->product_variant_id : '',
                'unit_id' => (string) $item->unit_id,
                'ordered_quantity' => rtrim(rtrim(number_format((float) $item->ordered_quantity, 6, '.', ''), '0'), '.'),
                'requested_delivery_date' => $item->requested_delivery_date?->toDateString() ?? '',
                'instructions' => $item->instructions ?? '',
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
         availabilityUrl: @js(route('sales.availability')),
         addRow() {
             this.rows.push({
                 product_id: '',
                 product_variant_id: '',
                 unit_id: '',
                 ordered_quantity: '',
                 requested_delivery_date: '',
                 instructions: '',
             });
         },
         removeRow(index) {
             if (this.rows.length > 1) this.rows.splice(index, 1);
         },
         variantsFor(productId) {
             if (! productId) return [];
             return this.variants.filter(v => v.product_id === String(productId));
         },
         onProductChange(row) {
             const valid = this.variantsFor(row.product_id).some(v => v.id === String(row.product_variant_id));
             if (! valid) row.product_variant_id = '';
             row.stock = null;
             row.stockError = null;
         },
         number(value) {
             return Number(value ?? 0).toLocaleString(undefined, { maximumFractionDigits: 6 });
         },
         async checkStock(row) {
             row.stockError = null;
             row.stock = null;

             if (! row.product_id) {
                 row.stockError = 'Pick a product first.';
                 return;
             }

             row.stockLoading = true;

             try {
                 const url = new URL(this.availabilityUrl, window.location.origin);
                 url.searchParams.set('product_id', row.product_id);
                 if (row.product_variant_id) url.searchParams.set('product_variant_id', row.product_variant_id);

                 const response = await fetch(url.toString(), { headers: { Accept: 'application/json' } });
                 if (! response.ok) throw new Error('Availability lookup failed.');

                 row.stock = await response.json();
             } catch (error) {
                 row.stockError = error.message;
             } finally {
                 row.stockLoading = false;
             }
         }
     }">

    <x-card title="Order header" subtitle="Quantity-only sales order — no prices, rates, or tax fields.">
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="field-label" for="customer_id"><span class="text-rose-500">*</span> Customer</label>
                <select id="customer_id" name="customer_id" required class="field">
                    <option value="">Select a customer…</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id', $so?->customer_id) === (string) $customer->id)>
                            {{ $customer->code }} — {{ $customer->name }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('customer_id')" class="mt-1" />
            </div>

            <x-text-field label="SO number" name="so_number" :value="$so?->so_number" placeholder="Auto (SO-000001)"
                          hint="Leave blank to auto-generate sequentially." />

            <div>
                <label class="field-label" for="branch_id">Branch</label>
                <select id="branch_id" name="branch_id" class="field">
                    <option value="">Company-wide</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) old('branch_id', $so?->branch_id) === (string) $branch->id)>
                            {{ $branch->code }} — {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <x-text-field label="Order date" name="order_date" type="date" required
                          :value="old('order_date', $so?->order_date?->toDateString() ?? now()->toDateString())" />

            <x-text-field label="Requested delivery" name="requested_delivery_date" type="date"
                          :value="old('requested_delivery_date', $so?->requested_delivery_date?->toDateString())" />

            <x-text-field label="Customer PO no." name="customer_po_no" :value="old('customer_po_no', $so?->customer_po_no)"
                          placeholder="PO/2026/123" hint="The customer's own reference." />

            <div class="sm:col-span-2 lg:col-span-3">
                <label class="field-label" for="notes">Notes</label>
                <textarea id="notes" name="notes" rows="2" class="field">{{ old('notes', $so?->notes) }}</textarea>
            </div>
        </div>
    </x-card>

    <x-card title="Order lines" subtitle="Each line records the ordered quantity in its unit and the converted stock quantity in the product's stock unit.">
        <x-slot name="actions">
            <button type="button" @click="addRow()" class="btn-secondary">
                <x-icon name="plus" :size="15" /> Add line
            </button>
        </x-slot>

        <div class="space-y-4">
            <template x-for="(row, index) in rows" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-surface-soft" x-text="'Line #' + (index + 1)"></span>
                        <button type="button" x-show="rows.length > 1" @click="removeRow(index)"
                                class="btn-icon-danger" title="Remove line" aria-label="Remove line">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'line-product-' + index">Product *</label>
                            <select :id="'line-product-' + index" :name="'items[' + index + '][product_id]'"
                                    x-model="row.product_id" @change="onProductChange(row)" required class="field">
                                <option value="">Select product…</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->code }} — {{ $product->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'line-variant-' + index">Variant</label>
                            <select :id="'line-variant-' + index" :name="'items[' + index + '][product_variant_id]'"
                                    x-model="row.product_variant_id" @change="row.stock = null" class="field">
                                <option value="">Whole product</option>
                                <template x-for="variant in variantsFor(row.product_id)" :key="variant.id">
                                    <option :value="variant.id" x-text="variant.label"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'line-unit-' + index">Unit *</label>
                            <select :id="'line-unit-' + index" :name="'items[' + index + '][unit_id]'"
                                    x-model="row.unit_id" required class="field">
                                <option value="">Select unit…</option>
                                @foreach ($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'line-qty-' + index">Ordered quantity *</label>
                            <input :id="'line-qty-' + index" :name="'items[' + index + '][ordered_quantity]'"
                                   x-model="row.ordered_quantity" type="number" step="any" min="0.000001" required class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'line-eta-' + index">Line delivery date</label>
                            <input :id="'line-eta-' + index" :name="'items[' + index + '][requested_delivery_date]'"
                                   x-model="row.requested_delivery_date" type="date" class="field">
                        </div>

                        <div class="sm:col-span-2">
                            <label class="field-label" :for="'line-note-' + index">Instructions</label>
                            <input :id="'line-note-' + index" :name="'items[' + index + '][instructions]'"
                                   x-model="row.instructions" type="text" placeholder="Packing or labelling instructions" class="field">
                        </div>

                        <div class="flex flex-col justify-end">
                            <button type="button" @click="checkStock(row)" class="btn-secondary"
                                    :disabled="row.stockLoading" x-text="row.stockLoading ? 'Checking…' : 'Check stock'"></button>
                        </div>
                    </div>

                    <template x-if="row.stock">
                        <p class="mt-3 rounded-lg border border-brand-500/30 bg-brand-500/5 px-3 py-2 text-xs text-surface-ink">
                            Stock in the product's stock unit —
                            on hand <span class="font-mono font-semibold" x-text="number(row.stock.on_hand)"></span>
                            · reserved <span class="font-mono font-semibold" x-text="number(row.stock.reserved)"></span>
                            · <span class="font-semibold text-brand-700 dark:text-brand-300">available <span class="font-mono" x-text="number(row.stock.available)"></span></span>
                            <template x-if="row.stock.addresses && row.stock.addresses.length">
                                <span class="block pt-1 text-surface-soft"
                                      x-text="row.stock.addresses.map(a => (a.godown_code + (a.location_code ? ' · ' + a.location_code : '')) + ': ' + number(a.available)).join('  |  ')"></span>
                            </template>
                        </p>
                    </template>

                    <template x-if="row.stockError">
                        <p class="mt-3 text-xs text-rose-600 dark:text-rose-400" x-text="row.stockError"></p>
                    </template>
                </div>
            </template>
        </div>

        <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
            <button type="submit" class="btn-primary">{{ $isEdit ? 'Save draft' : 'Create draft order' }}</button>
            <a href="{{ $isEdit ? route('sales.orders.show', $so) : route('sales.orders.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</div>
