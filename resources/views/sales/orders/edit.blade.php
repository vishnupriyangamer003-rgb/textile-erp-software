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
<x-app-layout :title="'Edit '.$so->so_number">
    <x-page-header
        :title="'Edit '.$so->so_number"
        :subtitle="'Draft sales order for '.($so->customer?->name ?? 'a customer').' — lines are replaced on save.'"
    >
        <x-slot name="actions">
            <a href="{{ route('sales.orders.show', $so) }}" class="btn-secondary">Back to order</a>
        </x-slot>
    </x-page-header>

    @include('sales._tabs')

    <form method="post" action="{{ route('sales.orders.update', $so) }}">
        @csrf
        @method('PUT')
        @include('sales.orders._form')
    </form>
</x-app-layout>
