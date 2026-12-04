<x-app-layout :title="'Edit '.$productType->name">
    <x-page-header title="Edit product type" subtitle="Types with categories or products must be deactivated instead of deleted.">
        <x-slot name="actions">
            <a href="{{ route('masters.product-types.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.product-types.update', $productType) }}">
            @csrf
            @method('PUT')
            @include('masters.product_types._form', ['productType' => $productType])
        </form>
    </div>
</x-app-layout>
