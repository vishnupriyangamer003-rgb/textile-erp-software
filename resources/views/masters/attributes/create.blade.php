<x-app-layout title="New attribute">
    <x-page-header title="New attribute" subtitle="Typed attributes are validated across products and variant generation.">
        <x-slot name="actions">
            <a href="{{ route('masters.attributes.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.attributes.store') }}">
            @csrf
            @include('masters.attributes._form')
        </form>
    </div>
</x-app-layout>
