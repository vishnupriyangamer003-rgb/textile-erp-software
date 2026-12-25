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
    $selectedProduct = (string) old('product_id', '');
    $selectedVariant = (string) old('product_variant_id', '');
    $selectedDepartment = (string) old('department_id', '');
    $selectedMethod = (string) old('method', 'stock_based');
    $selectedRequirement = (string) old('sales_production_requirement_id', '');

    $salesLineOptions = $salesOrders->flatMap(function ($so) {
        return $so->items
            ->filter(fn ($item) => $item->remainingToDispatch() > 0)
            ->map(fn ($item) => [
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'label' => $so->so_number.' · Line '.$item->line_no.' ('.($so->customer?->name ?? 'Customer').' · rem '.rtrim(rtrim(number_format((float) $item->remainingToDispatch(), 6, '.', ''), '0'), '.').')',
                'remaining' => (float) $item->remainingToDispatch(),
            ]);
    })->values();

    $oldLinks = old('links', []);
@endphp

<x-app-layout title="New manufacturing order">
    <x-page-header
        title="New manufacturing order"
        subtitle="Creates a draft MO, explodes the active approved BOM into material requirements, and snapshots active production stages."
    >
        <x-slot name="actions">
            <a href="{{ route('production.orders.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('production._tabs')

    <div class="max-w-4xl"
         x-data="{
             productId: @js($selectedProduct),
             method: @js($selectedMethod),
             salesLines: @js($salesLineOptions),
             links: @js($oldLinks ?: []),
             syncVariants() {
                 const select = this.$refs.variantSelect;
                 if (! select) return;
                 let reset = false;
                 for (const opt of select.options) {
                     if (! opt.value) continue;
                     const match = ! this.productId || opt.dataset.product === this.productId;
                     opt.hidden = ! match;
                     opt.disabled = ! match;
                     if (! match && opt.selected) reset = true;
                 }
                 if (reset) select.value = '';
             },
             addLink() {
                 const matching = this.salesLines.filter((l) => ! this.productId || String(l.product_id) === String(this.productId));
                 const first = matching[0] || null;
                 this.links.push({
                     sales_order_id: first ? first.sales_order_id : '',
                     sales_order_item_id: first ? first.sales_order_item_id : '',
                     linked_quantity: first ? first.remaining : '',
                 });
             },
             removeLink(index) {
                 this.links.splice(index, 1);
             },
             onSelectLine(index, event) {
                 const opt = event.target.options[event.target.selectedIndex];
                 if (! opt || ! opt.value) {
                     this.links[index].sales_order_id = '';
                     this.links[index].sales_order_item_id = '';
                     return;
                 }
                 this.links[index].sales_order_id = opt.dataset.so || '';
                 this.links[index].sales_order_item_id = opt.value;
                 if (! this.links[index].linked_quantity && opt.dataset.rem) {
                     this.links[index].linked_quantity = opt.dataset.rem;
                 }
             }
         }"
         x-init="syncVariants()">
        <form method="post" action="{{ route('production.orders.store') }}" class="space-y-6">
            @csrf

            <x-card title="Order details">
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="product_id" class="field-label">
                            <span class="text-rose-500">*</span> Product
                        </label>
                        <select id="product_id" name="product_id" required class="field"
                                x-model="productId" @change="syncVariants()">
                            <option value="">Select a product…</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected($selectedProduct === (string) $product->id)>
                                    {{ $product->code }} — {{ $product->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('product_id')" class="mt-1" />
                    </div>

                    <div>
                        <label for="product_variant_id" class="field-label">Variant</label>
                        <select id="product_variant_id" name="product_variant_id" x-ref="variantSelect" class="field">
                            <option value="">Product level (no variant)</option>
                            @foreach ($variants as $variant)
                                <option value="{{ $variant->id }}"
                                        data-product="{{ $variant->product_id }}"
                                        @selected($selectedVariant === (string) $variant->id)>
                                    {{ $variant->sku }} — {{ $variant->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('product_variant_id')" class="mt-1" />
                    </div>

                    <div>
                        <label for="method" class="field-label">
                            <span class="text-rose-500">*</span> Manufacturing method
                        </label>
                        <select id="method" name="method" required class="field" x-model="method">
                            <option value="stock_based" @selected($selectedMethod === 'stock_based')>
                                Stock-based (all good output enters balance stock)
                            </option>
                            <option value="order_based" @selected($selectedMethod === 'order_based')>
                                Order-based (allocates to linked sales lines first, excess to stock)
                            </option>
                        </select>
                        <p class="mt-1 text-xs text-surface-soft">
                            Must be permitted by the selected department's production policy.
                        </p>
                        <x-input-error :messages="$errors->get('method')" class="mt-1" />
                    </div>

                    <div>
                        <label for="department_id" class="field-label">Department</label>
                        <select id="department_id" name="department_id" class="field">
                            <option value="">No specific department (both methods allowed)</option>
                            @foreach ($departments as $department)
                                @php($permitted = $department->permitted_production_methods ? implode(', ', $department->permitted_production_methods) : 'all methods')
                                <option value="{{ $department->id }}" @selected($selectedDepartment === (string) $department->id)>
                                    {{ $department->code }} — {{ $department->name }} ({{ $permitted }})
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
                    </div>

                    <x-text-field label="Planned quantity" name="planned_quantity" type="number" step="0.000001" min="0.000001"
                                  :value="old('planned_quantity')" required placeholder="100" />

                    <div>
                        <label for="stock_unit_id" class="field-label">Stock unit (optional override)</label>
                        <select id="stock_unit_id" name="stock_unit_id" class="field">
                            <option value="">Use product default stock/production unit</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}" @selected((string) old('stock_unit_id', '') === (string) $unit->id)>
                                    {{ $unit->code }} — {{ $unit->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('stock_unit_id')" class="mt-1" />
                    </div>

                    <x-text-field label="Order number (optional)" name="order_number" :value="old('order_number')"
                                  placeholder="Auto-generated (MO-000001)"
                                  hint="Uppercase letters, digits, dashes or underscores; leave blank to auto-number." />

                    <div>
                        <label for="sales_production_requirement_id" class="field-label">Bind sales shortfall (optional)</label>
                        <select id="sales_production_requirement_id" name="sales_production_requirement_id" class="field">
                            <option value="">None</option>
                            @foreach ($requirements as $req)
                                <option value="{{ $req->id }}" @selected($selectedRequirement === (string) $req->id)>
                                    {{ $req->salesOrder?->so_number }} line {{ $req->salesOrderItem?->line_no }} — shortfall {{ rtrim(rtrim(number_format((float) $req->shortfall_quantity, 6, '.', ''), '0'), '.') }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('sales_production_requirement_id')" class="mt-1" />
                    </div>

                    <x-textarea-field label="Notes" name="notes" :value="old('notes')"
                                      placeholder="Optional shop-floor notes or batch instructions" class="sm:col-span-2" />
                </div>
            </x-card>

            <x-card title="Linked sales order claims"
                    subtitle="Required before starting an order-based MO. Good output allocates to these claims in order, and any excess enters balance stock."
                    x-show="method === 'order_based'" x-cloak>
                <x-slot name="actions">
                    <button type="button" class="btn-secondary py-1.5 text-xs" @click="addLink()">
                        <x-icon name="plus" :size="14" /> Add sales line
                    </button>
                </x-slot>

                <template x-if="links.length === 0">
                    <p class="text-sm text-surface-soft">
                        No sales lines linked yet. Click <strong>Add sales line</strong> to claim output for a confirmed sales order.
                    </p>
                </template>

                <div class="space-y-3" x-show="links.length > 0">
                    <template x-for="(link, index) in links" :key="index">
                        <div class="grid items-end gap-3 rounded-lg border border-surface-line bg-surface-base/60 p-3 sm:grid-cols-[1fr_160px_auto]">
                            <div>
                                <label class="field-label text-xs">Confirmed sales order line</label>
                                <input type="hidden" :name="`links[${index}][sales_order_id]`" :value="link.sales_order_id">
                                <select :name="`links[${index}][sales_order_item_id]`"
                                        class="field py-1.5 text-sm"
                                        required
                                        @change="onSelectLine(index, $event)">
                                    <option value="">Select sales line…</option>
                                    @foreach ($salesLineOptions as $opt)
                                        <option value="{{ $opt['sales_order_item_id'] }}"
                                                data-so="{{ $opt['sales_order_id'] }}"
                                                data-rem="{{ $opt['remaining'] }}">
                                            {{ $opt['label'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="field-label text-xs">Claim quantity</label>
                                <input type="number" step="0.000001" min="0.000001"
                                       :name="`links[${index}][linked_quantity]`"
                                       x-model="link.linked_quantity"
                                       placeholder="Full remaining"
                                       class="field py-1.5 font-mono text-sm">
                            </div>

                            <button type="button" class="btn-icon-danger" @click="removeLink(index)"
                                    title="Remove link" aria-label="Remove sales link">
                                <x-icon name="trash" :size="16" />
                            </button>
                        </div>
                    </template>
                </div>
            </x-card>

            <div class="flex items-center gap-3">
                <button type="submit" class="btn-primary">Create draft order</button>
                <a href="{{ route('production.orders.index') }}" class="btn-ghost">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
