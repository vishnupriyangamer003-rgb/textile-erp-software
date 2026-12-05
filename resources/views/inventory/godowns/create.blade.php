<x-app-layout title="New godown">
    <x-page-header title="New godown" subtitle="A godown is a warehouse or store — the top level of the stock address (godown → bin/rack).">
        <x-slot name="actions">
            <a href="{{ route('inventory.godowns.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('inventory.godowns.store') }}">
            @csrf
            @include('inventory.godowns._form')
        </form>
    </div>
</x-app-layout>
