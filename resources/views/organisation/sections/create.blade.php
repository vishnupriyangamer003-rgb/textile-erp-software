<x-app-layout title="New section">
    <x-page-header title="New section" subtitle="Sections belong to a department of the active company.">
        <x-slot name="actions">
            <a href="{{ route('organisation.sections.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.sections.store') }}">
            @csrf
            @include('organisation.sections._form')
        </form>
    </div>
</x-app-layout>
