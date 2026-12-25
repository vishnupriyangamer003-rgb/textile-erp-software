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
@php($company = $company ?? null)

<x-card title="Company details">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-text-field label="Name" name="name" :value="$company?->name" required placeholder="Aarav Textiles Pvt Ltd" class="sm:col-span-2" />

        <x-text-field label="Code" name="code" :value="$company?->code" required placeholder="ARV"
                      hint="Short key used in document numbers. Stored uppercase; unique across all companies." />

        <x-text-field label="Tax / registration id" name="tax_id" :value="$company?->tax_id" placeholder="Optional" />

        <x-text-field label="Email" name="email" type="email" :value="$company?->email" placeholder="info@example.com" />

        <x-text-field label="Phone" name="phone" :value="$company?->phone" placeholder="+91 …" />

        <x-textarea-field label="Address" name="address" :value="$company?->address" placeholder="Registered address" class="sm:col-span-2" />
    </div>

    <div class="mt-6 border-t border-surface-line pt-5">
        <x-checkbox-field label="Active (usable for new documents)"
                          name="is_active"
                          :checked="$company ? $company->is_active : true" />
    </div>

    <div class="mt-6 flex items-center gap-2">
        <button type="submit" class="btn-primary">Save company</button>
        <a href="{{ route('organisation.companies.index') }}" class="btn-ghost">Cancel</a>
    </div>
</x-card>
