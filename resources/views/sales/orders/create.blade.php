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
<x-app-layout title="New sales order">
    <x-page-header
        title="New sales order"
        subtitle="Promise stock to a customer. Check availability per line before you commit to a delivery date."
    >
        <x-slot name="actions">
            <a href="{{ route('sales.orders.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    <form method="post" action="{{ route('sales.orders.store') }}">
        @csrf
        @include('sales.orders._form')
    </form>
</x-app-layout>
