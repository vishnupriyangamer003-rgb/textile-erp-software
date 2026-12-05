<x-app-layout title="New unit">
    <x-page-header title="New unit" subtitle="Unit codes are shared by every company in this installation.">
        <x-slot name="actions">
            <a href="{{ route('units.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('units.store') }}">
            @csrf
            @include('units._form')
        </form>
    </div>
</x-app-layout>
