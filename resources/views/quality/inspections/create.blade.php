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
<x-app-layout title="New inspection">
    <x-page-header
        title="New inspection"
        subtitle="Point the record at a lot — a receipt, one of its lines, a package or a batch reference — then measure it against a standard."
    >
        <x-slot name="actions">
            <a href="{{ route('quality.inspections.index') }}" class="btn-ghost">Back to inspections</a>
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    <form method="post" action="{{ route('quality.inspections.store') }}"
          x-data="{
              grns: @js($grns->map(fn ($grn) => ['id' => $grn->id, 'grn_number' => $grn->grn_number])->values()),
              lines: @js($lines),
              products: @js($products->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])->values()),
              variants: @js($variants->map(fn ($v) => ['id' => $v->id, 'product_id' => $v->product_id, 'sku' => $v->sku, 'name' => $v->name])->values()),
              packages: @js($packages->map(fn ($p) => ['id' => $p->id, 'package_code' => $p->package_code, 'product_id' => $p->product_id])->values()),
              standards: @js($standards->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'inspection_stage' => $s->inspection_stage])->values()),
              goodsReceiptId: @js((string) old('goods_receipt_id', $prefill['goods_receipt_id'] ?? '')),
              goodsReceiptItemId: @js((string) old('goods_receipt_item_id', $prefill['goods_receipt_item_id'] ?? '')),
              productId: @js((string) old('product_id', $prefill['product_id'] ?? '')),
              variantId: @js((string) old('product_variant_id', '')),
              packageId: @js((string) old('inventory_package_id', '')),
              standardId: @js((string) old('quality_standard_id', '')),
              stage: @js((string) old('inspection_stage', 'receipt')),
              unitId: @js((string) old('unit_id', '')),
              init() {
                  if (this.goodsReceiptItemId) this.applyLine();
                  if (this.standardId) this.applyStandard();
              },
              linesFor(grnId) {
                  if (! grnId) return this.lines;
                  return this.lines.filter(l => String(l.goods_receipt_id) === String(grnId));
              },
              applyLine() {
                  const line = this.lines.find(l => String(l.id) === String(this.goodsReceiptItemId));
                  if (! line) return;
                  this.goodsReceiptId = String(line.goods_receipt_id);
                  this.productId = String(line.product_id ?? '');
                  this.variantId = String(line.product_variant_id ?? '');
                  this.unitId = String(line.unit_id ?? '');
              },
              applyStandard() {
                  const standard = this.standards.find(s => String(s.id) === String(this.standardId));
                  if (standard && standard.inspection_stage) this.stage = standard.inspection_stage;
              },
              variantsFor(productId) {
                  if (! productId) return this.variants;
                  return this.variants.filter(v => String(v.product_id) === String(productId));
              },
              packagesFor(productId) {
                  if (! productId) return this.packages;
                  return this.packages.filter(p => String(p.product_id) === String(productId));
              }
          }"
          x-init="init()">
        @csrf

        <x-card title="Lot under inspection">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="goods_receipt_id" class="field-label">Goods receipt</label>
                    <select id="goods_receipt_id" name="goods_receipt_id" class="field" x-model="goodsReceiptId"
                            @change="goodsReceiptItemId = ''">
                        <option value="">— standalone inspection —</option>
                        @foreach ($grns as $grn)
                            <option value="{{ $grn->id }}">{{ $grn->grn_number }} ({{ $grn->status }})</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('goods_receipt_id')" class="mt-1" />
                </div>

                <div>
                    <label for="goods_receipt_item_id" class="field-label">Receipt line</label>
                    <select id="goods_receipt_item_id" name="goods_receipt_item_id" class="field" x-model="goodsReceiptItemId"
                            @change="applyLine()">
                        <option value="">— whole receipt / no line —</option>
                        <template x-for="line in linesFor(goodsReceiptId)" :key="line.id">
                            <option :value="line.id" x-text="line.label"></option>
                        </template>
                    </select>
                    <p class="mt-1 text-xs text-surface-soft">Picking a line carries its receipt, product and unit across — the direct GRN → inspection link.</p>
                    <x-input-error :messages="$errors->get('goods_receipt_item_id')" class="mt-1" />
                </div>

                <div>
                    <label for="product_id" class="field-label">Item</label>
                    <select id="product_id" name="product_id" class="field" x-model="productId">
                        <option value="">— choose a product —</option>
                        @foreach ($products as $product)
                            <option value="{{ $product->id }}">{{ $product->code }} — {{ $product->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('product_id')" class="mt-1" />
                </div>

                <div>
                    <label for="product_variant_id" class="field-label">Variant</label>
                    <select id="product_variant_id" name="product_variant_id" class="field" x-model="variantId">
                        <option value="">— any variant —</option>
                        <template x-for="variant in variantsFor(productId)" :key="variant.id">
                            <option :value="variant.id" x-text="variant.sku + ' — ' + variant.name"></option>
                        </template>
                    </select>
                    <x-input-error :messages="$errors->get('product_variant_id')" class="mt-1" />
                </div>

                <div>
                    <label for="inventory_package_id" class="field-label">Package</label>
                    <select id="inventory_package_id" name="inventory_package_id" class="field" x-model="packageId">
                        <option value="">— loose lot —</option>
                        <template x-for="pkg in packagesFor(productId)" :key="pkg.id">
                            <option :value="pkg.id" x-text="pkg.package_code"></option>
                        </template>
                    </select>
                    <x-input-error :messages="$errors->get('inventory_package_id')" class="mt-1" />
                </div>

                <x-text-field label="Batch reference" name="lot_reference" :value="old('lot_reference')"
                              placeholder="BATCH-2026-118"
                              hint="Used when there is no receipt or package to link to." />
            </div>

            <div class="mt-4 rounded-lg border border-surface-line bg-surface-muted/50 px-4 py-3 text-xs text-surface-soft">
                A lot link is mandatory — without one the record could never authorise a disposition later.
                Provide at least one of: receipt, line, item, package or batch reference.
            </div>
        </x-card>

        <x-card title="Scope & standard" class="mt-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="quality_standard_id" class="field-label">Quality standard</label>
                    <select id="quality_standard_id" name="quality_standard_id" class="field"
                            x-model="standardId" @change="applyStandard()">
                        <option value="">— none (free-form inspection) —</option>
                        @foreach ($standards as $standard)
                            <option value="{{ $standard->id }}">{{ $standard->code }} — {{ $standard->name }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('quality_standard_id')" class="mt-1" />
                </div>

                <div>
                    <label for="inspection_stage" class="field-label">Stage</label>
                    <select id="inspection_stage" name="inspection_stage" class="field" x-model="stage">
                        <option value="receipt" @selected(old('inspection_stage', 'receipt') === 'receipt')>Incoming / receipt</option>
                        <option value="in_process" @selected(old('inspection_stage', 'receipt') === 'in_process')>In process</option>
                        <option value="final" @selected(old('inspection_stage', 'receipt') === 'final')>Final</option>
                    </select>
                    <x-input-error :messages="$errors->get('inspection_stage')" class="mt-1" />
                </div>

                <x-text-field label="Inspected quantity" name="inspected_quantity" type="number"
                              :value="old('inspected_quantity')" required placeholder="10"
                              hint="How much this inspection covers — accepted + rejected + held must add up to it at sign-off." />

                <div>
                    <label for="unit_id" class="field-label"><span class="text-rose-500">*</span> Unit</label>
                    <select id="unit_id" name="unit_id" class="field" x-model="unitId" required>
                        <option value="">— choose a unit —</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->code }}{{ $unit->symbol ? ' ('.$unit->symbol.')' : '' }}</option>
                        @endforeach
                    </select>
                    <x-input-error :messages="$errors->get('unit_id')" class="mt-1" />
                </div>
            </div>

            <div class="mt-4">
                <x-textarea-field label="Notes" name="notes" :value="old('notes')" />
            </div>
        </x-card>

        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="btn-primary">Open inspection</button>
            <a href="{{ route('quality.inspections.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </form>
</x-app-layout>
