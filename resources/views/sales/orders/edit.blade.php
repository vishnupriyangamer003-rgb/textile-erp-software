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
