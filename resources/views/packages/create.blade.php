<x-app-layout title="New package">
    <x-page-header title="New package" subtitle="A physical roll, bag, box, bundle, cone or bale of a product.">
        <x-slot name="actions">
            <a href="{{ route('packages.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('packages.store') }}">
            @csrf
            @include('packages._form')
        </form>
    </div>
</x-app-layout>
