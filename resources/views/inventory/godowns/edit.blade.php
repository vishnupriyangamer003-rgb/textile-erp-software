<x-app-layout title="Edit godown">
    <x-page-header title="Edit {{ $godown->code }}" subtitle="Codes are unique inside the company. A godown with stock history can only be deactivated, never deleted.">
        <x-slot name="actions">
            <a href="{{ route('inventory.godowns.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('inventory.godowns.update', $godown) }}">
            @csrf
            @method('PUT')
            @include('inventory.godowns._form')
        </form>
    </div>
</x-app-layout>
