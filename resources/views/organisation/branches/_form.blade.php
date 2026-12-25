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
@php($branch = $branch ?? null)

<x-card title="Branch details">
    <div class="mb-5 flex items-center gap-2 rounded-lg border border-surface-line bg-surface-muted/60 px-4 py-3 text-sm">
        <span class="font-semibold text-surface-soft">Company:</span>
        <span class="font-semibold text-surface-ink">{{ app(\App\Support\CurrentCompany::class)->name() ?? '—' }}</span>
        <span class="text-xs text-surface-soft">(switch from the Companies screen)</span>
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <x-text-field label="Name" name="name" :value="$branch?->name" required placeholder="Mill Road Unit" class="sm:col-span-2" />

        <x-text-field label="Code" name="code" :value="$branch?->code" required placeholder="MILL1"
                      hint="Unique inside this company. Stored uppercase." />

        <x-text-field label="Phone" name="phone" :value="$branch?->phone" placeholder="+91 …" />

        <x-textarea-field label="Address" name="address" :value="$branch?->address" placeholder="Site address" class="sm:col-span-2" />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active" name="is_active" :checked="$branch ? $branch->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save branch</button>
        <a href="{{ route('organisation.branches.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
