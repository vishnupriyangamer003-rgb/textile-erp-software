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
{{--
    Shared party form (PLAN Phase 2 task 2.5).
    Suppliers and customers have the same shape; only the labels, the routes and
    the optional `payment_terms` field differ. Callers pass a single `$party`
    config array so the markup lives in exactly one place:

        @include('masters.partials.party-form', ['party' => [
            'model'            => $supplier | null,   // null on the create page
            'routeBase'        => 'masters.suppliers', // 'masters.customers'
            'headline'         => 'Supplier details',
            'submitLabel'      => 'Save supplier',
            'showPaymentTerms' => true|false,
        ]])
--}}
@php
    $model = $party['model'] ?? null;
    $routeBase = $party['routeBase'];
    $headline = $party['headline'] ?? 'Details';
    $submitLabel = $party['submitLabel'] ?? 'Save';
    $showPaymentTerms = $party['showPaymentTerms'] ?? false;
@endphp

<form method="post" action="{{ $model ? route($routeBase.'.update', $model) : route($routeBase.'.store') }}">
    @csrf
    @if ($model)
        @method('PUT')
    @endif

    <x-card :title="$headline">
        <div class="grid gap-5 sm:grid-cols-2">
            <x-text-field label="Code" name="code" :value="$model?->code" required placeholder="SUP-001"
                          hint="Unique inside this company. Stored uppercase." />

            <x-text-field label="Name" name="name" :value="$model?->name" required placeholder="Sri Dhanalakshmi Yarns" />
        </div>

        <div class="mt-6 grid gap-5 border-t border-surface-line pt-5 sm:grid-cols-3">
            <x-text-field label="Contact person" name="contact_person" :value="$model?->contact_person"
                          placeholder="Ravi Kumar" />

            <x-text-field label="Phone" name="phone" :value="$model?->phone" placeholder="+91 98765 43210" />

            <x-text-field label="Email" name="email" type="email" :value="$model?->email" placeholder="sales@vendor.in" />
        </div>

        <div class="mt-6 grid gap-5 border-t border-surface-line pt-5 sm:grid-cols-2">
            <x-text-field label="Address" name="address" :value="$model?->address" placeholder="12, Textile Mill Road"
                          class="sm:col-span-2" />

            <x-text-field label="City" name="city" :value="$model?->city" placeholder="Tiruppur" />
            <x-text-field label="State" name="state" :value="$model?->state" placeholder="Tamil Nadu" />
            <x-text-field label="Pincode" name="pincode" :value="$model?->pincode" placeholder="641604" />
            <x-text-field label="Country" name="country" :value="$model?->country" placeholder="India" />
        </div>

        <div class="mt-6 grid gap-5 border-t border-surface-line pt-5 sm:grid-cols-2">
            <x-text-field label="Tax number (GSTIN / VAT)" name="tax_number" :value="$model?->tax_number"
                          hint="Operational reference only — the ERP has no Accounts module." />

            @if ($showPaymentTerms)
                <x-text-field label="Payment terms" name="payment_terms" :value="$model?->payment_terms"
                              placeholder="30 days after receipt" hint="Free text, shown on purchase documents." />
            @endif

            <x-text-field label="Notes" name="notes" :value="$model?->notes" class="sm:col-span-2" />
        </div>

        <div class="mt-6 border-t border-surface-line pt-5">
            <x-checkbox-field label="Active" name="is_active" :checked="$model ? $model->is_active : true" />
        </div>

        <div class="mt-6 flex items-center gap-2">
            <button type="submit" class="btn-primary">{{ $submitLabel }}</button>
            <a href="{{ route($routeBase.'.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </x-card>
</form>
