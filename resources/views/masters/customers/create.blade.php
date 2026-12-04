<x-app-layout title="New customer">
    <x-page-header title="New customer" subtitle="Customers belong to the active company.">
        <x-slot name="actions">
            <a href="{{ route('masters.customers.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        @include('masters.partials.party-form', ['party' => [
            'model' => null,
            'routeBase' => 'masters.customers',
            'headline' => 'Customer details',
            'submitLabel' => 'Save customer',
            'showPaymentTerms' => false,
        ]])
    </div>
</x-app-layout>
