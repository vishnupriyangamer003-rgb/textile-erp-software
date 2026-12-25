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
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');

    $ordersJson = $orders->map(fn ($order) => [
        'id' => (string) $order->id,
        'label' => $order->so_number.' — '.($order->customer?->name ?? 'Customer'),
        'items' => $order->items->map(fn ($item) => [
            'id' => (string) $item->id,
            'label' => 'Line '.$item->line_no.' · '.($item->product?->code ?? 'Product').($item->variant ? ' ('.$item->variant->sku.')' : ''),
            'product_id' => (string) $item->product_id,
            'product_variant_id' => $item->product_variant_id ? (string) $item->product_variant_id : '',
            'stock_unit_id' => (string) $item->stock_unit_id,
            'stock_unit_code' => $item->stockUnit?->code,
            'unit_id' => (string) $item->unit_id,
            'remaining' => $item->remainingToDispatch(),
            'allocations' => $item->allocations
                ->filter(fn ($allocation) => in_array($allocation->status, ['active', 'partially_dispatched'], true))
                ->map(fn ($allocation) => [
                    'id' => (string) $allocation->id,
                    'label' => ($allocation->godown?->code ?? '').' · '.($allocation->location?->code ?? 'whole godown')
                        .' — '.$fmt($allocation->remainingQuantity()).' '.$allocation->stockUnit?->code,
                    'godown_id' => (string) $allocation->godown_id,
                    'location_id' => $allocation->location_id ? (string) $allocation->location_id : '',
                ])->values(),
        ])->values(),
    ])->values();

    $locationsJson = $godowns->flatMap(fn ($godown) => $godown->locations->map(fn ($location) => [
        'id' => (string) $location->id,
        'godown_id' => (string) $godown->id,
        'label' => $godown->code.' · '.$location->code.' — '.$location->name,
    ]))->values();

    $packagesJson = $packages->map(fn ($package) => [
        'id' => (string) $package->id,
        'label' => $package->package_code.' — '.$fmt($package->available_quantity),
        'product_id' => (string) $package->product_id,
        'product_variant_id' => $package->product_variant_id ? (string) $package->product_variant_id : '',
        'godown_id' => (string) $package->godown_id,
        'location_id' => $package->location_id ? (string) $package->location_id : '',
        'stock_unit_id' => (string) $package->stock_unit_id,
    ])->values();
@endphp

<x-app-layout title="New dispatch">
    <x-page-header
        title="New dispatch"
        subtitle="Pick a confirmed sales order, choose the storage address (or an existing allocation), and stage the quantities."
    >
        <x-slot name="actions">
            <a href="{{ route('sales.dispatches.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    @if ($errors->any())
        <ul class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @if ($orders->isEmpty())
        <x-card>
            <x-empty
                title="No confirmed sales orders"
                description="Confirm a sales order first — only confirmed or partially dispatched orders can be dispatched."
                icon="receipt"
            >
                <x-slot name="action">
                    <a href="{{ route('sales.orders.index') }}" class="btn-primary">Go to sales orders</a>
                </x-slot>
            </x-empty>
        </x-card>
    @else
        <form method="post" action="{{ route('sales.dispatches.store') }}"
              x-data="{
                  orders: @js($ordersJson),
                  locations: @js($locationsJson),
                  packages: @js($packagesJson),
                  selectedOrder: @js((string) ($selectedOrderId ?? '')),
                  rows: [],
                  init() { this.loadLines(); },
                  order() { return this.orders.find(o => o.id === String(this.selectedOrder)); },
                  loadLines() {
                      const order = this.order();
                      this.rows = order
                          ? order.items.map(item => ({
                              sales_order_item_id: item.id,
                              label: item.label,
                              product_id: item.product_id,
                              product_variant_id: item.product_variant_id,
                              stock_unit_id: item.stock_unit_id,
                              stock_unit_code: item.stock_unit_code,
                              unit_id: item.unit_id,
                              remaining: item.remaining,
                              allocations: item.allocations,
                              dispatched_quantity: '',
                              godown_id: '',
                              location_id: '',
                              sales_allocation_id: '',
                              inventory_package_id: '',
                              note: '',
                          }))
                          : [];
                  },
                  removeRow(index) { this.rows.splice(index, 1); },
                  locationsFor(godownId) {
                      return godownId ? this.locations.filter(l => l.godown_id === String(godownId)) : [];
                  },
                  onAllocationChange(row) {
                      const allocation = row.allocations.find(a => a.id === String(row.sales_allocation_id));
                      if (! allocation) return;
                      row.godown_id = allocation.godown_id;
                      row.location_id = allocation.location_id;
                      row.inventory_package_id = '';
                  },
                  packagesFor(row) {
                      if (! row.godown_id) return [];
                      return this.packages.filter(p => p.product_id === String(row.product_id)
                          && p.product_variant_id === String(row.product_variant_id ?? '')
                          && p.godown_id === String(row.godown_id)
                          && p.location_id === String(row.location_id ?? '')
                          && p.stock_unit_id === String(row.stock_unit_id));
                  },
                  number(value) { return Number(value ?? 0).toLocaleString(undefined, { maximumFractionDigits: 6 }); }
              }">
            @csrf

            <div class="space-y-6">
                <x-card title="Dispatch header" subtitle="One dispatch belongs to one confirmed sales order.">
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <div class="lg:col-span-2">
                            <label class="field-label" for="sales_order_id"><span class="text-rose-500">*</span> Sales order</label>
                            <select id="sales_order_id" name="sales_order_id" x-model="selectedOrder" @change="loadLines()" required class="field">
                                @foreach ($orders as $order)
                                    <option value="{{ $order->id }}">
                                        {{ $order->so_number }} — {{ $order->customer?->name }}
                                    </option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('sales_order_id')" class="mt-1" />
                        </div>

                        <x-text-field label="Dispatch number" name="dispatch_number" placeholder="Auto (DSP-000001)"
                                      hint="Leave blank to auto-generate sequentially." />

                        <x-text-field label="Dispatch date" name="dispatch_date" type="date" required :value="now()->toDateString()" />

                        <div>
                            <label class="field-label" for="branch_id">Branch</label>
                            <select id="branch_id" name="branch_id" class="field">
                                <option value="">Company-wide</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->code }} — {{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <x-text-field label="Delivery reference" name="delivery_reference" placeholder="LR / docket no." />
                        <x-text-field label="Vehicle no." name="vehicle_no" placeholder="TN 38 AB 1234" />

                        <div class="sm:col-span-2 lg:col-span-3">
                            <label class="field-label" for="notes">Notes</label>
                            <textarea id="notes" name="notes" rows="2" class="field"></textarea>
                        </div>
                    </div>
                </x-card>

                <x-card title="Dispatch lines" subtitle="Quantities are entered in the line unit and converted to the product's stock unit on save.">
                    <div class="space-y-4">
                        <template x-for="(row, index) in rows" :key="index">
                            <div class="rounded-xl border border-surface-line bg-surface-base/40 p-4">
                                <div class="mb-3 flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold uppercase tracking-wider text-surface-soft">
                                        <span x-text="row.label"></span>
                                        <span class="ml-2 font-normal normal-case text-surface-soft">remaining <span class="font-mono" x-text="number(row.remaining)"></span> <span x-text="row.stock_unit_code"></span></span>
                                    </span>
                                    <button type="button" @click="removeRow(index)" class="btn-icon-danger"
                                            title="Remove line" aria-label="Remove line">
                                        <x-icon name="trash" :size="15" />
                                    </button>
                                </div>

                                <input type="hidden" :name="'items[' + index + '][sales_order_item_id]'" :value="row.sales_order_item_id">

                                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <label class="field-label" :for="'d-qty-' + index">Dispatch quantity *</label>
                                        <input :id="'d-qty-' + index" :name="'items[' + index + '][dispatched_quantity]'"
                                               x-model="row.dispatched_quantity" type="number" step="any" min="0.000001" required class="field">
                                    </div>

                                    <div>
                                        <label class="field-label" :for="'d-unit-' + index">Unit *</label>
                                        <select :id="'d-unit-' + index" :name="'items[' + index + '][unit_id]'" x-model="row.unit_id" required class="field">
                                            @foreach ($units as $unit)
                                                <option value="{{ $unit->id }}">{{ $unit->code }} — {{ $unit->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div>
                                        <label class="field-label" :for="'d-alloc-' + index">Consume allocation</label>
                                        <select :id="'d-alloc-' + index" :name="'items[' + index + '][sales_allocation_id]'"
                                                x-model="row.sales_allocation_id" @change="onAllocationChange(row)" class="field">
                                            <option value="">No allocation (unallocated issue)</option>
                                            <template x-for="allocation in row.allocations" :key="allocation.id">
                                                <option :value="allocation.id" x-text="allocation.label"></option>
                                            </template>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="field-label" :for="'d-godown-' + index">Godown *</label>
                                        <select :id="'d-godown-' + index" :name="'items[' + index + '][godown_id]'"
                                                x-model="row.godown_id" @change="row.location_id = ''; row.inventory_package_id = ''"
                                                required class="field">
                                            <option value="">Select godown…</option>
                                            @foreach ($godowns as $godown)
                                                <option value="{{ $godown->id }}">{{ $godown->code }} — {{ $godown->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div>
                                        <label class="field-label" :for="'d-location-' + index">Location</label>
                                        <select :id="'d-location-' + index" :name="'items[' + index + '][location_id]'"
                                                x-model="row.location_id" @change="row.inventory_package_id = ''" class="field">
                                            <option value="">Whole godown</option>
                                            <template x-for="location in locationsFor(row.godown_id)" :key="location.id">
                                                <option :value="location.id" x-text="location.label"></option>
                                            </template>
                                        </select>
                                    </div>

                                    <div>
                                        <label class="field-label" :for="'d-package-' + index">Package</label>
                                        <select :id="'d-package-' + index" :name="'items[' + index + '][inventory_package_id]'"
                                                x-model="row.inventory_package_id" :disabled="! row.godown_id" class="field">
                                            <option value="">No physical package</option>
                                            <template x-for="package in packagesFor(row)" :key="package.id">
                                                <option :value="package.id" x-text="package.label"></option>
                                            </template>
                                        </select>
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label class="field-label" :for="'d-note-' + index">Note</label>
                                        <input :id="'d-note-' + index" :name="'items[' + index + '][note]'"
                                               x-model="row.note" type="text" maxlength="500" class="field">
                                    </div>
                                </div>
                            </div>
                        </template>

                        <template x-if="rows.length === 0">
                            <p class="text-sm text-surface-soft">This order has no open lines to dispatch.</p>
                        </template>
                    </div>

                    <div class="mt-6 flex items-center gap-2 border-t border-surface-line pt-5">
                        <button type="submit" class="btn-primary" :disabled="rows.length === 0">Stage draft dispatch</button>
                        <a href="{{ route('sales.dispatches.index') }}" class="btn-ghost">Cancel</a>
                    </div>
                </x-card>
            </div>
        </form>
    @endif
</x-app-layout>
