<x-app-layout title="New formula">
    <x-page-header
        title="New formula"
        subtitle="Define the expression, its variables, conditional overrides and the test cases approval must pass."
    >
        <x-slot name="actions">
            <a href="{{ route('formulas.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    <form method="post" action="{{ route('formulas.store') }}">
        @csrf
        @include('formulas._form')
    </form>
</x-app-layout>
