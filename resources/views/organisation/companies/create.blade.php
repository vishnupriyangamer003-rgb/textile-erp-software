<x-app-layout title="New company">
    <x-page-header
        title="New company"
        subtitle="A company owns branches, departments and sections, and scopes every document in the system."
    >
        <x-slot name="actions">
            <a href="{{ route('organisation.companies.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.companies.store') }}">
            @csrf
            @include('organisation.companies._form')
        </form>
    </div>
</x-app-layout>
