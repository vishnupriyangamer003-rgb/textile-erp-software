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
<x-app-layout :title="'Edit '.$supplier->name">
    <x-page-header title="Edit supplier" subtitle="Referenced by purchase orders and GRN in later phases.">
        <x-slot name="actions">
            <a href="{{ route('masters.suppliers.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        @include('masters.partials.party-form', ['party' => [
            'model' => $supplier,
            'routeBase' => 'masters.suppliers',
            'headline' => 'Supplier details',
            'submitLabel' => 'Save supplier',
            'showPaymentTerms' => true,
        ]])
    </div>
</x-app-layout>
