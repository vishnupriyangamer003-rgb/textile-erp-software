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
<x-card title="Package details">
    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label class="input-label" for="product_id">Product <span class="text-rose-500">*</span></label>
            <select id="product_id" name="product_id" class="field" required>
                <option value="">Choose a product…</option>
                @foreach ($products as $product)
                    <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>
                        {{ $product->code }} — {{ $product->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="input-label" for="product_variant_id">Variant</label>
            <select id="product_variant_id" name="product_variant_id" class="field">
                <option value="">Whole product (no variant)</option>
                @foreach ($variants as $variant)
                    <option value="{{ $variant->id }}" @selected((string) old('product_variant_id') === (string) $variant->id)>
                        {{ $variant->sku }} — {{ $variant->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="input-label" for="package_type_id">Package type <span class="text-rose-500">*</span></label>
            <select id="package_type_id" name="package_type_id" class="field" required>
                <option value="">Choose…</option>
                @foreach ($packageTypes as $type)
                    <option value="{{ $type->id }}" @selected((string) old('package_type_id') === (string) $type->id)>
                        {{ $type->code }}{{ $type->symbol ? ' — '.$type->symbol : '' }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-surface-soft">Packaging category only — never a measurement.</p>
        </div>

        <div>
            <label class="input-label" for="stock_unit_id">Stock unit <span class="text-rose-500">*</span></label>
            <select id="stock_unit_id" name="stock_unit_id" class="field" required>
                <option value="">Choose…</option>
                @foreach ($stockUnits as $unit)
                    <option value="{{ $unit->id }}" @selected((string) old('stock_unit_id') === (string) $unit->id)>
                        {{ $unit->code }}{{ $unit->symbol ? ' — '.$unit->symbol : '' }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-surface-soft">The measurement the quantity is expressed in (m, kg …).</p>
        </div>

        <div>
            <label class="input-label" for="quantity_type">Quantity type <span class="text-rose-500">*</span></label>
            <select id="quantity_type" name="quantity_type" class="field" required>
                <option value="actual" @selected(old('quantity_type', 'actual') === 'actual')>Actual (variable — measured, e.g. a 45.5 m roll)</option>
                <option value="standard" @selected(old('quantity_type') === 'standard')>Standard (declared — e.g. a 25 kg bag)</option>
            </select>
        </div>

        <x-text-field label="Quantity" name="original_quantity" type="number" step="any" min="0"
                      :value="old('original_quantity')" required placeholder="45.5"
                      hint="The quantity this package starts with." />

        <x-text-field label="Standard quantity" name="standard_quantity" type="number" step="any" min="0"
                      :value="old('standard_quantity')" placeholder="25"
                      hint="Required when the quantity type is standard." />

        <x-text-field label="Package code" name="package_code" :value="old('package_code')" placeholder="R-000123"
                      hint="Leave blank to generate a sequential code." />
    </div>

    <div class="mt-5 grid gap-5 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="input-label" for="note">Note</label>
            <textarea id="note" name="note" rows="2" class="field"
                      placeholder="Received against GRN-204, shade lot 12">{{ old('note') }}</textarea>
        </div>
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save package</button>
        <a href="{{ route('packages.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
