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
@php($productType = $productType ?? null)

<x-card title="Product type details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-text-field label="Code" name="code" :value="$productType?->code" required placeholder="FAB"
                      hint="Unique inside this company. Stored uppercase." />

        <x-text-field label="Name" name="name" :value="$productType?->name" required placeholder="Fabric" />

        <x-textarea-field label="Description" name="description" :value="$productType?->description"
                          placeholder="Woven, knitted and grey fabrics" class="sm:col-span-2" />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$productType ? $productType->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save product type</button>
        <a href="{{ route('masters.product-types.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
