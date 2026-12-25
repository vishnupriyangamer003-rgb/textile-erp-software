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
<x-app-layout :title="'Edit '.$product->name">
    <x-page-header title="Edit product" subtitle="Update specifications, sync variant combinations, or manage individual SKUs and barcodes.">
        <x-slot name="actions">
            <a href="{{ route('masters.products.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    @php
        $editingVariantId = old('_variant_id');
        $manualOpen = (bool) old('_manual_variant');
    @endphp

    <div class="space-y-8" data-modal-content>
        <div class="max-w-4xl">
            <form method="post" action="{{ route('masters.products.update', $product) }}">
                @csrf
                @method('PUT')
                @include('masters.products._form', ['product' => $product])
            </form>
        </div>

        <x-card title="Product variants"
                subtitle="Sync generates cartesian combinations from active variant-flagged attributes; individual SKUs, barcodes and status can also be maintained inline."
                :pad="false">
            <x-slot name="actions">
                @can('masters.update')
                    <form method="post" action="{{ route('masters.products.variants.sync', $product) }}" data-modal-stay>
                        @csrf
                        <button type="submit" class="btn-primary">Sync combinations</button>
                    </form>
                @endcan
            </x-slot>

            @if ($variants->isEmpty())
                <x-empty
                    title="No variants yet"
                    description="Click Sync combinations to generate SKUs from variant-flagged attributes, or add a manual variant below."
                    icon="tag"
                />
            @else
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>SKU</th>
                            <th>Barcode</th>
                            <th>Name</th>
                            <th>Combination</th>
                            <th>Active</th>
                            @can('masters.update')
                                <th class="text-right">Save</th>
                            @endcan
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($variants as $variant)
                            @php
                                $rowHasErrors = (string) $editingVariantId === (string) $variant->id && $errors->any();
                                $formId = 'variant-form-'.$variant->id;
                            @endphp
                            <tr>
                                <td class="min-w-[160px]">
                                    @can('masters.update')
                                        <input type="text" form="{{ $formId }}" name="sku"
                                               value="{{ $rowHasErrors ? old('sku') : $variant->sku }}"
                                               class="field py-1 font-mono text-xs" required aria-label="SKU">
                                        @if ($rowHasErrors)
                                            <x-input-error :messages="$errors->get('sku')" class="mt-1" />
                                        @endif
                                    @else
                                        <span class="font-mono text-xs font-semibold">{{ $variant->sku }}</span>
                                    @endcan
                                </td>
                                <td class="min-w-[150px]">
                                    @can('masters.update')
                                        <input type="text" form="{{ $formId }}" name="barcode"
                                               value="{{ $rowHasErrors ? old('barcode') : $variant->barcode }}"
                                               placeholder="Optional"
                                               class="field py-1 font-mono text-xs" aria-label="Barcode">
                                        @if ($rowHasErrors)
                                            <x-input-error :messages="$errors->get('barcode')" class="mt-1" />
                                        @endif
                                    @else
                                        <span class="font-mono text-xs text-surface-soft">{{ $variant->barcode ?: '—' }}</span>
                                    @endcan
                                </td>
                                <td class="min-w-[200px]">
                                    @can('masters.update')
                                        <input type="text" form="{{ $formId }}" name="name"
                                               value="{{ $rowHasErrors ? old('name') : $variant->name }}"
                                               class="field py-1 text-xs" required aria-label="Variant name">
                                        @if ($rowHasErrors)
                                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                                        @endif
                                    @else
                                        <span class="font-semibold">{{ $variant->name }}</span>
                                    @endcan
                                </td>
                                <td>
                                    <div class="flex flex-wrap gap-1">
                                        @forelse ((array) $variant->combination as $entry)
                                            <span class="pill pill-neutral">
                                                {{ $entry['code'] ?? 'ATTR' }}: {{ $entry['value'] ?? '' }}
                                            </span>
                                        @empty
                                            <span class="text-xs text-surface-soft">—</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td>
                                    @can('masters.update')
                                        <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-semibold">
                                            <input type="hidden" form="{{ $formId }}" name="is_active" value="0">
                                            <input type="checkbox" form="{{ $formId }}" name="is_active" value="1"
                                                   class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                                                   @checked($rowHasErrors ? old('is_active') === '1' : $variant->is_active)>
                                            <span>{{ $variant->is_active ? 'Active' : 'Inactive' }}</span>
                                        </label>
                                    @else
                                        @if ($variant->is_active)
                                            <span class="pill pill-success">Active</span>
                                        @else
                                            <span class="pill pill-neutral">Inactive</span>
                                        @endif
                                    @endcan
                                </td>
                                @can('masters.update')
                                    <td class="text-right">
                                        <form id="{{ $formId }}" method="post" action="{{ route('masters.products.variants.update', [$product, $variant]) }}" data-modal-stay>
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="_variant_id" value="{{ $variant->id }}">
                                            <button type="submit" class="btn-secondary py-1 text-xs">Save</button>
                                        </form>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @can('masters.update')
                <div x-data="{
                        open: @js($manualOpen),
                        productCode: @js(strtoupper($product->code)),
                        suggestSku() {
                            const skuInput = this.$refs.manualSku;
                            if (! skuInput) return;
                            const parts = [this.productCode];
                            const selects = this.$el.querySelectorAll('[data-axis-select]');
                            for (const sel of selects) {
                                const opt = sel.options[sel.selectedIndex];
                                if (! opt || ! opt.value) return;
                                parts.push(opt.dataset.token || opt.value.replace(/[^A-Za-z0-9]+/g, '').toUpperCase());
                            }
                            if (selects.length > 0 && ! skuInput.dataset.touched) {
                                skuInput.value = parts.join('-');
                            }
                        }
                    }"
                     class="border-t border-surface-line bg-surface-muted/30 p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm font-bold text-surface-ink">Add manual variant</h3>
                            <p class="text-xs text-surface-soft">
                                Enforces duplicate-combination checks and per-company SKU/barcode uniqueness.
                            </p>
                        </div>
                        <button type="button" class="btn-secondary py-1.5 text-xs" @click="open = ! open">
                            <span x-text="open ? 'Hide form' : 'Add manual variant'"></span>
                        </button>
                    </div>

                    <form x-show="open" x-cloak method="post" action="{{ route('masters.products.variants.store', $product) }}" data-modal-stay class="mt-5 grid gap-4 sm:grid-cols-2">
                        @csrf
                        <input type="hidden" name="_manual_variant" value="1">

                        @if ($variantAxes->isNotEmpty())
                            @foreach ($variantAxes as $axis)
                                @php($axisKey = 'axes.'.$axis->id)
                                <div>
                                    <label for="manual_axis_{{ $axis->id }}" class="field-label">
                                        <span class="text-rose-500">*</span> {{ $axis->name }}
                                    </label>
                                    <select id="manual_axis_{{ $axis->id }}" name="axes[{{ $axis->id }}]"
                                            data-axis-select @change="suggestSku()" class="field" required>
                                        <option value="">Select {{ $axis->name }}…</option>
                                        @foreach ($axis->options as $opt)
                                            <option value="{{ $opt->value }}"
                                                    data-token="{{ $opt->skuToken() }}"
                                                    @selected($manualOpen && (string) old($axisKey) === (string) $opt->value)>
                                                {{ $opt->value }}{{ $opt->code ? ' ('.$opt->code.')' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if ($manualOpen)
                                        <x-input-error :messages="$errors->get($axisKey)" class="mt-1" />
                                    @endif
                                </div>
                            @endforeach

                            @if ($manualOpen && $errors->has('axes'))
                                <div class="sm:col-span-2">
                                    <x-input-error :messages="$errors->get('axes')" />
                                </div>
                            @endif
                        @else
                            <div class="sm:col-span-2 rounded-lg border border-surface-line bg-surface-card p-3 text-xs text-surface-soft">
                                No active variant-flagged dropdown/multiselect attributes exist for this company. Enter a manual variant name and SKU below.
                            </div>
                        @endif

                        <div>
                            <label for="manual_sku" class="field-label">
                                <span class="text-rose-500">*</span> SKU
                            </label>
                            <input id="manual_sku" type="text" name="sku" x-ref="manualSku"
                                   @input="$el.dataset.touched = '1'"
                                   value="{{ $manualOpen ? old('sku') : '' }}"
                                   placeholder="{{ strtoupper($product->code) }}-CUSTOM"
                                   class="field font-mono" required>
                            @if ($manualOpen)
                                <x-input-error :messages="$errors->get('sku')" class="mt-1" />
                            @endif
                        </div>

                        <div>
                            <label for="manual_barcode" class="field-label">Barcode</label>
                            <input id="manual_barcode" type="text" name="barcode"
                                   value="{{ $manualOpen ? old('barcode') : '' }}"
                                   placeholder="Optional"
                                   class="field font-mono">
                            @if ($manualOpen)
                                <x-input-error :messages="$errors->get('barcode')" class="mt-1" />
                            @endif
                        </div>

                        <div>
                            <label for="manual_name" class="field-label">
                                @if ($variantAxes->isEmpty())<span class="text-rose-500">*</span>@endif
                                Variant name
                            </label>
                            <input id="manual_name" type="text" name="name"
                                   value="{{ $manualOpen ? old('name') : '' }}"
                                   @required($variantAxes->isEmpty())
                                   placeholder="{{ $variantAxes->isNotEmpty() ? 'Auto-derived from combination if blank' : 'e.g. Standard Pack' }}"
                                   class="field">
                            @if ($manualOpen)
                                <x-input-error :messages="$errors->get('name')" class="mt-1" />
                            @endif
                        </div>

                        <div>
                            <label for="manual_description" class="field-label">Description</label>
                            <input id="manual_description" type="text" name="description"
                                   value="{{ $manualOpen ? old('description') : '' }}"
                                   placeholder="Optional notes"
                                   class="field">
                        </div>

                        <div class="sm:col-span-2 flex flex-wrap items-center justify-between gap-4 pt-2">
                            <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-semibold">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1"
                                       class="h-4 w-4 rounded border-surface-line text-brand-600 focus:ring-brand-500/40"
                                       @checked($manualOpen ? old('is_active', '1') === '1' : true)>
                                <span>Active</span>
                            </label>

                            <button type="submit" class="btn-primary">Add variant</button>
                        </div>
                    </form>
                </div>
            @endcan
        </x-card>
    </div>
</x-app-layout>
