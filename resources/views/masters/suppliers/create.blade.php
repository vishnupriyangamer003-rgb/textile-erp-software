<x-app-layout title="New supplier">
    <x-page-header title="New supplier" subtitle="Suppliers belong to the active company.">
        <x-slot name="actions">
            <a href="{{ route('masters.suppliers.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        @include('masters.partials.party-form', ['party' => [
            'model' => null,
            'routeBase' => 'masters.suppliers',
            'headline' => 'Supplier details',
            'submitLabel' => 'Save supplier',
            'showPaymentTerms' => true,
        ]])
    </div>
</x-app-layout>
