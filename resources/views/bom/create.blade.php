<x-app-layout title="New bill of materials">
    <x-page-header
        title="New bill of materials"
        subtitle="Add the components a finished product needs — fixed quantities or formula-driven, with optional substitutes."
    >
        <x-slot name="actions">
            <a href="{{ route('bom.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    <form method="post" action="{{ route('bom.store') }}">
        @csrf
        @include('bom._form')
    </form>
</x-app-layout>
