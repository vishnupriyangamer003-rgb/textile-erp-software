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
