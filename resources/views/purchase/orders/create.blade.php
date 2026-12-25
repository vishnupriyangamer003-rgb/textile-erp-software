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
<x-app-layout title="New purchase order">
    <x-page-header
        title="New purchase order"
        subtitle="Draft a multi-line procurement order with item classifications and optional target storage destinations."
    >
        <x-slot name="actions">
            <a href="{{ route('purchase.orders.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    <form method="post" action="{{ route('purchase.orders.store') }}">
        @csrf
        @include('purchase.orders._form')
    </form>
</x-app-layout>
