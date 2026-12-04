<x-app-layout :title="'Edit '.$customer->name">
    <x-page-header title="Edit customer" subtitle="Referenced by sales orders and dispatch in later phases.">
        <x-slot name="actions">
            <a href="{{ route('masters.customers.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        @include('masters.partials.party-form', ['party' => [
            'model' => $customer,
            'routeBase' => 'masters.customers',
            'headline' => 'Customer details',
            'submitLabel' => 'Save customer',
            'showPaymentTerms' => false,
        ]])
    </div>
</x-app-layout>
