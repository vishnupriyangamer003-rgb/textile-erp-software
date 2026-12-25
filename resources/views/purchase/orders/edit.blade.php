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
<x-app-layout :title="'Edit '.$po->po_number">
    <x-page-header
        :title="'Edit '.$po->po_number"
        subtitle="Draft purchase orders may be revised freely before submission or approval."
    >
        <x-slot name="actions">
            <a href="{{ route('purchase.orders.show', $po) }}" class="btn-secondary">Back to PO</a>
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    <form method="post" action="{{ route('purchase.orders.update', $po) }}">
        @csrf
        @method('PUT')
        @include('purchase.orders._form')
    </form>
</x-app-layout>
