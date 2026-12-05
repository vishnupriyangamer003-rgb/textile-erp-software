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
