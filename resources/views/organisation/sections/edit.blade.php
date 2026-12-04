<x-app-layout :title="'Edit '.$section->name">
    <x-page-header title="Edit section" subtitle="Sections are referenced by routing and WIP data in later phases.">
        <x-slot name="actions">
            <a href="{{ route('organisation.sections.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.sections.update', $section) }}">
            @csrf
            @method('PUT')
            @include('organisation.sections._form', ['section' => $section])
        </form>
    </div>
</x-app-layout>
