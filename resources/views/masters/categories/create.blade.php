<x-app-layout title="New category">
    <x-page-header title="New category" subtitle="Categories form a tree inside one product type.">
        <x-slot name="actions">
            <a href="{{ route('masters.categories.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.categories.store') }}">
            @csrf
            @include('masters.categories._form')
        </form>
    </div>
</x-app-layout>
