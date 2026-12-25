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

    $defaultAllocation = [
        'godown_id' => '',
        'location_id' => '',
        'department_id' => '',
        'quantity' => '',
        'override_reason' => '',
        'packages' => [],
    ];

    $defaultItem = [
        'purchase_order_item_id' => '',
        'item_classification' => 'raw_material',
        'product_id' => '',
        'product_variant_id' => '',
        'unit_id' => '',
        'pending_quantity' => null,
        'received_quantity' => '',
        'accepted_quantity' => '',
        'rejected_quantity' => 0,
        'held_quantity' => 0,
        'hold_reason' => '',
        'rejection_reason' => '',
        'notes' => '',
        'suggested_godown_id' => null,
        'suggested_location_id' => null,
        'suggestion_rule' => 'none',
        'allocations' => [$defaultAllocation],
    ];

    $initialItems = old('items');
    if (! is_array($initialItems) || $initialItems === []) {
        $initialItems = $prefilledItems !== [] ? $prefilledItems : [$defaultItem];
    } else {
        $initialItems = array_values(array_map(function ($row) use ($defaultItem, $defaultAllocation) {
            $merged = array_merge($defaultItem, is_array($row) ? $row : []);
            $allocs = is_array($merged['allocations'] ?? null) ? $merged['allocations'] : [];
            $merged['allocations'] = array_values(array_map(function ($alloc) use ($defaultAllocation) {
                $aMerged = array_merge($defaultAllocation, is_array($alloc) ? $alloc : []);
                $pkgs = is_array($aMerged['packages'] ?? null) ? $aMerged['packages'] : [];
                $aMerged['packages'] = array_values($pkgs);

                return $aMerged;
            }, $allocs));

            return $merged;
        }, $initialItems));
    }

    $variantsJson = $variants->map(fn ($v) => [
        'id' => (string) $v->id,
        'product_id' => (string) $v->product_id,
        'label' => $v->sku.' — '.$v->name,
    ])->values();

    $godownMap = $godowns->mapWithKeys(fn ($g) => [(string) $g->id => $g->code.' — '.$g->name]);
    $locationMap = $godowns->flatMap(fn ($g) => $g->locations)->mapWithKeys(fn ($l) => [(string) $l->id => $l->code.' — '.$l->name]);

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
         godownNames: @js($godownMap),
         locationNames: @js($locationMap),
         productSuggestions: @js($productSuggestions),
         isPoLinked: @js($po !== null),
         addRow() {
             this.rows.push({
                 purchase_order_item_id: '',
                 item_classification: 'raw_material',
                 product_id: '',
                 product_variant_id: '',
                 unit_id: '',
                 pending_quantity: null,
                 received_quantity: '',
                 accepted_quantity: '',
                 rejected_quantity: 0,
                 held_quantity: 0,
                 hold_reason: '',
                 rejection_reason: '',
                 notes: '',
                 suggested_godown_id: null,
                 suggested_location_id: null,
                 suggestion_rule: 'none',
                 allocations: [{ godown_id: '', location_id: '', department_id: '', quantity: '', override_reason: '', packages: [] }],
             });
         },
         removeRow(index) {
             if (this.rows.length > 1) {
                 this.rows.splice(index, 1);
             }
         },
         addAllocation(row) {
             row.allocations.push({
                 godown_id: row.suggested_godown_id ? String(row.suggested_godown_id) : '',
                 location_id: row.suggested_location_id ? String(row.suggested_location_id) : '',
                 department_id: '',
                 quantity: '',
                 override_reason: '',
                 packages: [],
             });
         },
         removeAllocation(row, aIdx) {
             row.allocations.splice(aIdx, 1);
         },
         addPackage(alloc) {
             if (! Array.isArray(alloc.packages)) alloc.packages = [];
             alloc.packages.push({
                 package_code: '',
                 package_type_id: '',
                 quantity_type: 'actual',
                 standard_quantity: '',
                 quantity: '',
                 note: '',
             });
         },
         removePackage(alloc, pIdx) {
             alloc.packages.splice(pIdx, 1);
         },
         variantsFor(productId) {
             if (! productId) return [];
             return this.variants.filter(v => v.product_id === String(productId));
         },
         locationsFor(godownId) {
             if (! godownId) return [];
             return this.locations.filter(l => l.godown_id === String(godownId));
         },
         refreshSuggestion(row) {
             if (row.purchase_order_item_id) return;
             const byProduct = this.productSuggestions[String(row.product_id)] || null;
             const sug = byProduct ? (byProduct[row.item_classification] || null) : null;
             if (! sug) {
                 row.suggested_godown_id = null;
                 row.suggested_location_id = null;
                 row.suggestion_rule = 'none';
                 return;
             }
             row.suggested_godown_id = sug.godown_id;
             row.suggested_location_id = sug.location_id;
             row.suggestion_rule = sug.rule;
             if (row.allocations.length === 1 && ! row.allocations[0].godown_id && sug.godown_id) {
                 row.allocations[0].godown_id = String(sug.godown_id);
                 row.allocations[0].location_id = sug.location_id ? String(sug.location_id) : '';
             }
         },
         onProductChange(row) {
             const valid = this.variantsFor(row.product_id).some(v => v.id === String(row.product_variant_id));
             if (! valid) row.product_variant_id = '';
             this.refreshSuggestion(row);
         },
         onAllocGodownChange(alloc) {
             const valid = this.locationsFor(alloc.godown_id).some(l => l.id === String(alloc.location_id));
             if (! valid) alloc.location_id = '';
         },
         isOverride(row, alloc) {
             if (! row.suggested_godown_id || ! alloc.godown_id) return false;
             if (String(alloc.godown_id) !== String(row.suggested_godown_id)) return true;
             if (row.suggested_location_id && String(alloc.location_id || '') !== String(row.suggested_location_id)) return true;
             return false;
         },
         suggestionLabel(row) {
             if (! row.suggested_godown_id) return 'No active godown suggested';
             const g = this.godownNames[String(row.suggested_godown_id)] || ('Godown #' + row.suggested_godown_id);
             const l = row.suggested_location_id ? (' · ' + (this.locationNames[String(row.suggested_location_id)] || ('Bin #' + row.suggested_location_id))) : '';
             return g + l + ' (' + (row.suggestion_rule || 'auto').replace(/_/g, ' ') + ')';
         },
         allocSum(row) {
             return row.allocations.reduce((sum, a) => sum + (parseFloat(a.quantity) || 0), 0);
         }
     }">

    @if ($po === null && $approvedOrders->isNotEmpty())
        <x-card title="Link to an approved purchase order (optional)" subtitle="Pick an approved PO to prefill pending lines and suggested storage targets, or leave blank for a standalone receipt.">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-[260px] flex-1">
                    <label class="field-label" for="po_picker">Approved purchase order</label>
                    <select id="po_picker" class="field"
                            onchange="if (this.value) { window.location = '{{ route('purchase.grns.create') }}?purchase_order_id=' + this.value; }">
                        <option value="">Standalone GRN (no PO)…</option>
                        @foreach ($approvedOrders as $order)
                            <option value="{{ $order->id }}">
                                {{ $order->po_number }} — {{ $order->supplier?->name }} ({{ str_replace('_', ' ', $order->status) }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-card>
    @endif

    <x-card title="Receipt header">
        @if ($po !== null)
            <input type="hidden" name="purchase_order_id" value="{{ $po->id }}">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-brand-500/30 bg-brand-500/5 px-4 py-3 text-sm">
                <div>
                    Receiving against PO <strong class="font-mono">{{ $po->po_number }}</strong>
                    · Supplier: <strong>{{ $po->supplier?->code }} — {{ $po->supplier?->name }}</strong>
                </div>
                <a href="{{ route('purchase.grns.create') }}" class="text-xs font-semibold text-surface-soft hover:underline">
                    Switch to standalone GRN
                </a>
            </div>
        @endif

        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="field-label" for="supplier_id"><span class="text-rose-500">*</span> Supplier</label>
                @if ($po !== null)
                    <input type="hidden" name="supplier_id" value="{{ $po->supplier_id }}">
                    <input type="text" readonly class="field bg-surface-muted/60"
                           value="{{ $po->supplier?->code }} — {{ $po->supplier?->name }}">
                @else
                    <select id="supplier_id" name="supplier_id" required class="field">
                        <option value="">Select a supplier…</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>
                                {{ $supplier->code }} — {{ $supplier->name }}
                            </option>
                        @endforeach
                    </select>
                @endif
                <x-input-error :messages="$errors->get('supplier_id')" class="mt-1" />
            </div>

            <x-text-field label="GRN number" name="grn_number" :value="old('grn_number')" placeholder="Auto (GRN-000001)"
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

            <x-text-field label="Receipt date" name="receipt_date" type="date"
                          :value="old('receipt_date', now()->toDateString())" required />

            <x-text-field label="Supplier challan no." name="supplier_challan_no" :value="old('supplier_challan_no')" placeholder="CH-4419" />

            <x-text-field label="Vehicle no." name="vehicle_no" :value="old('vehicle_no')" placeholder="TN-39-AB-1234" />

            <x-textarea-field label="Notes" name="notes" :value="old('notes')"
                              placeholder="Gate entry or inspection remarks" class="sm:col-span-2 lg:col-span-3" />
        </div>
    </x-card>

    <x-card title="Receipt lines, QA split & storage allocations"
            subtitle="Accepted + Rejected + Held must equal Received. Accepted stock must be fully allocated across godowns; Held and Rejected quantities never enter on-hand stock.">
        <x-slot name="actions">
            @if ($po === null)
                <button type="button" @click="addRow()" class="btn-secondary">
                    <x-icon name="plus" :size="15" /> Add line
                </button>
            @endif
        </x-slot>

        <div class="space-y-6">
            <template x-for="(row, index) in rows" :key="index">
                <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-surface-soft"
                                  x-text="'Line #' + (index + 1)"></span>
                            <template x-if="row.pending_quantity !== null">
                                <span class="pill pill-info" x-text="'PO pending: ' + row.pending_quantity"></span>
                            </template>
                            <span class="pill pill-neutral" x-text="'Suggested: ' + suggestionLabel(row)"></span>
                        </div>

                        <button type="button"
                                x-show="! isPoLinked && rows.length > 1"
                                @click="removeRow(index)"
                                class="btn-icon-danger"
                                title="Remove line"
                                aria-label="Remove line">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </div>

                    <template x-if="row.purchase_order_item_id">
                        <input type="hidden" :name="'items[' + index + '][purchase_order_item_id]'" :value="row.purchase_order_item_id">
                    </template>

                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="field-label" :for="'grn-class-' + index"><span class="text-rose-500">*</span> Classification</label>
                            <select :id="'grn-class-' + index"
                                    :name="'items[' + index + '][item_classification]'"
                                    x-model="row.item_classification"
                                    @change="refreshSuggestion(row)"
                                    required class="field">
                                @foreach ($classifications as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="field-label" :for="'grn-product-' + index"><span class="text-rose-500">*</span> Product</label>
                            <select :id="'grn-product-' + index"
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
                            <label class="field-label" :for="'grn-variant-' + index">Variant</label>
                            <select :id="'grn-variant-' + index"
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
                            <label class="field-label" :for="'grn-unit-' + index"><span class="text-rose-500">*</span> Receipt unit</label>
                            <select :id="'grn-unit-' + index"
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
                            <label class="field-label" :for="'grn-rec-' + index"><span class="text-rose-500">*</span> Received qty</label>
                            <input :id="'grn-rec-' + index"
                                   :name="'items[' + index + '][received_quantity]'"
                                   x-model="row.received_quantity"
                                   type="number" step="any" min="0.000001" required class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'grn-acc-' + index"><span class="text-rose-500">*</span> Accepted qty</label>
                            <input :id="'grn-acc-' + index"
                                   :name="'items[' + index + '][accepted_quantity]'"
                                   x-model="row.accepted_quantity"
                                   type="number" step="any" min="0" required class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'grn-held-' + index">Held qty (QA hold)</label>
                            <input :id="'grn-held-' + index"
                                   :name="'items[' + index + '][held_quantity]'"
                                   x-model="row.held_quantity"
                                   type="number" step="any" min="0" class="field">
                        </div>

                        <div>
                            <label class="field-label" :for="'grn-rej-' + index">Rejected qty</label>
                            <input :id="'grn-rej-' + index"
                                   :name="'items[' + index + '][rejected_quantity]'"
                                   x-model="row.rejected_quantity"
                                   type="number" step="any" min="0" class="field">
                        </div>

                        <div class="sm:col-span-2" x-show="parseFloat(row.held_quantity || 0) > 0">
                            <label class="field-label" :for="'grn-hold-reason-' + index">Quality hold reason</label>
                            <input :id="'grn-hold-reason-' + index"
                                   :name="'items[' + index + '][hold_reason]'"
                                   x-model="row.hold_reason"
                                   type="text" maxlength="255" placeholder="Moisture check or shade verification pending" class="field">
                        </div>

                        <div class="sm:col-span-2" x-show="parseFloat(row.rejected_quantity || 0) > 0">
                            <label class="field-label" :for="'grn-rej-reason-' + index">Rejection reason</label>
                            <input :id="'grn-rej-reason-' + index"
                                   :name="'items[' + index + '][rejection_reason]'"
                                   x-model="row.rejection_reason"
                                   type="text" maxlength="255" placeholder="Transit damage or wrong count" class="field">
                        </div>

                        <div class="sm:col-span-2 lg:col-span-4">
                            <label class="field-label" :for="'grn-note-' + index">Line notes</label>
                            <input :id="'grn-note-' + index"
                                   :name="'items[' + index + '][notes]'"
                                   x-model="row.notes"
                                   type="text" maxlength="500" placeholder="Supplier lot or batch remarks" class="field">
                        </div>
                    </div>

                    {{-- Split allocations for accepted quantity --}}
                    <template x-if="parseFloat(row.accepted_quantity || 0) > 0">
                        <div class="rounded-lg border border-surface-line bg-surface-card p-3">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs font-bold uppercase tracking-wider text-surface-soft">
                                Putaway allocations
                                <span class="ml-2 font-mono font-normal"
                                      x-text="'Allocated: ' + allocSum(row) + ' / ' + (parseFloat(row.accepted_quantity) || 0)"></span>
                            </div>
                            <button type="button" @click="addAllocation(row)" class="btn-secondary py-1 text-xs">
                                <x-icon name="plus" :size="14" /> Split allocation
                            </button>
                        </div>

                        <div class="space-y-3">
                            <template x-for="(alloc, aIdx) in row.allocations" :key="aIdx">
                                <div class="rounded-lg border border-surface-line/80 bg-surface-base/40 p-3 space-y-3">
                                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                        <div>
                                            <label class="field-label text-xs" :for="'alloc-gw-' + index + '-' + aIdx"><span class="text-rose-500">*</span> Godown</label>
                                            <select :id="'alloc-gw-' + index + '-' + aIdx"
                                                    :name="'items[' + index + '][allocations][' + aIdx + '][godown_id]'"
                                                    x-model="alloc.godown_id"
                                                    @change="onAllocGodownChange(alloc)"
                                                    :required="parseFloat(row.accepted_quantity || 0) > 0"
                                                    class="field py-1.5 text-xs">
                                                <option value="">Choose godown…</option>
                                                @foreach ($godowns as $godown)
                                                    <option value="{{ $godown->id }}">{{ $godown->code }} — {{ $godown->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label class="field-label text-xs" :for="'alloc-loc-' + index + '-' + aIdx">Location / bin</label>
                                            <select :id="'alloc-loc-' + index + '-' + aIdx"
                                                    :name="'items[' + index + '][allocations][' + aIdx + '][location_id]'"
                                                    x-model="alloc.location_id"
                                                    class="field py-1.5 text-xs">
                                                <option value="">Godown level</option>
                                                <template x-for="loc in locationsFor(alloc.godown_id)" :key="loc.id">
                                                    <option :value="loc.id" x-text="loc.label"></option>
                                                </template>
                                            </select>
                                        </div>

                                        <div>
                                            <label class="field-label text-xs" :for="'alloc-dept-' + index + '-' + aIdx">Department</label>
                                            <select :id="'alloc-dept-' + index + '-' + aIdx"
                                                    :name="'items[' + index + '][allocations][' + aIdx + '][department_id]'"
                                                    x-model="alloc.department_id"
                                                    class="field py-1.5 text-xs">
                                                <option value="">None</option>
                                                @foreach ($departments as $department)
                                                    <option value="{{ $department->id }}">{{ $department->code }} — {{ $department->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label class="field-label text-xs" :for="'alloc-qty-' + index + '-' + aIdx"><span class="text-rose-500">*</span> Quantity</label>
                                            <input :id="'alloc-qty-' + index + '-' + aIdx"
                                                   :name="'items[' + index + '][allocations][' + aIdx + '][quantity]'"
                                                   x-model="alloc.quantity"
                                                   type="number" step="any" min="0.000001"
                                                   :required="parseFloat(row.accepted_quantity || 0) > 0"
                                                   class="field py-1.5 text-xs">
                                        </div>

                                        <div class="flex items-end justify-between gap-2">
                                            <button type="button" @click="addPackage(alloc)" class="btn-secondary py-1.5 text-xs">
                                                + Package
                                            </button>
                                            <button type="button"
                                                    x-show="row.allocations.length > 1"
                                                    @click="removeAllocation(row, aIdx)"
                                                    class="btn-icon-danger"
                                                    title="Remove allocation"
                                                    aria-label="Remove allocation">
                                                <x-icon name="trash" :size="14" />
                                            </button>
                                        </div>
                                    </div>

                                    <div x-show="isOverride(row, alloc)" class="rounded-md border border-amber-500/40 bg-amber-500/10 p-2.5">
                                        <div class="mb-1 flex items-center gap-2 text-xs font-semibold text-amber-800 dark:text-amber-200">
                                            <span class="pill pill-warning">Destination override</span>
                                            <span>Requires <code>purchase.approve</code> permission and a mandatory reason.</span>
                                        </div>
                                        <input :name="'items[' + index + '][allocations][' + aIdx + '][override_reason]'"
                                               x-model="alloc.override_reason"
                                               type="text" maxlength="255"
                                               placeholder="Reason for overriding the suggested storage destination"
                                               class="field py-1 text-xs">
                                    </div>

                                    {{-- Optional physical packages inside this allocation --}}
                                    <div x-show="alloc.packages && alloc.packages.length > 0" class="space-y-2 border-t border-surface-line/60 pt-2">
                                        <div class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">
                                            Physical packages (in stock unit; remaining allocation stays loose stock)
                                        </div>
                                        <template x-for="(pkg, pIdx) in alloc.packages" :key="pIdx">
                                            <div class="grid gap-2 sm:grid-cols-6 items-end">
                                                <div>
                                                    <label class="input-label text-[11px]">Code</label>
                                                    <input :name="'items[' + index + '][allocations][' + aIdx + '][packages][' + pIdx + '][package_code]'"
                                                           x-model="pkg.package_code"
                                                           type="text" placeholder="Auto" class="field py-1 text-xs">
                                                </div>
                                                <div>
                                                    <label class="input-label text-[11px]"><span class="text-rose-500">*</span> Type</label>
                                                    <select :name="'items[' + index + '][allocations][' + aIdx + '][packages][' + pIdx + '][package_type_id]'"
                                                            x-model="pkg.package_type_id"
                                                            required class="field py-1 text-xs">
                                                        <option value="">Type…</option>
                                                        @foreach ($packageTypes as $pt)
                                                            <option value="{{ $pt->id }}">{{ $pt->code }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="input-label text-[11px]">Qty type</label>
                                                    <select :name="'items[' + index + '][allocations][' + aIdx + '][packages][' + pIdx + '][quantity_type]'"
                                                            x-model="pkg.quantity_type"
                                                            class="field py-1 text-xs">
                                                        <option value="actual">Actual</option>
                                                        <option value="standard">Standard</option>
                                                    </select>
                                                </div>
                                                <div x-show="pkg.quantity_type === 'standard'">
                                                    <label class="input-label text-[11px]">Std qty</label>
                                                    <input :name="'items[' + index + '][allocations][' + aIdx + '][packages][' + pIdx + '][standard_quantity]'"
                                                           x-model="pkg.standard_quantity"
                                                           type="number" step="any" min="0.000001" class="field py-1 text-xs">
                                                </div>
                                                <div>
                                                    <label class="input-label text-[11px]"><span class="text-rose-500">*</span> Qty</label>
                                                    <input :name="'items[' + index + '][allocations][' + aIdx + '][packages][' + pIdx + '][quantity]'"
                                                           x-model="pkg.quantity"
                                                           type="number" step="any" min="0.000001" required class="field py-1 text-xs">
                                                </div>
                                                <div class="flex items-end gap-1">
                                                    <input :name="'items[' + index + '][allocations][' + aIdx + '][packages][' + pIdx + '][note]'"
                                                           x-model="pkg.note"
                                                           type="text" placeholder="Note" class="field py-1 text-xs">
                                                    <button type="button" @click="removePackage(alloc, pIdx)"
                                                            class="btn-icon-danger h-7 w-7 shrink-0" title="Remove package">
                                                        <x-icon name="trash" :size="13" />
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-2 border-t border-surface-line pt-5">
            <button type="submit" name="post_now" value="0" class="btn-secondary">Save as draft</button>
            @can('purchase.update')
                <button type="submit" name="post_now" value="1" class="btn-primary">Save &amp; post to stock</button>
            @endcan
            <a href="{{ route('purchase.grns.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</div>
