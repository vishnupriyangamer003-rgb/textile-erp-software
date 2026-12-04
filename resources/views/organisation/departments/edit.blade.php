<x-app-layout :title="'Edit '.$department->name">
    <x-page-header title="Edit department" subtitle="Moving it to another branch keeps its sections attached.">
        <x-slot name="actions">
            <a href="{{ route('organisation.departments.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.departments.update', $department) }}">
            @csrf
            @method('PUT')
            @include('organisation.departments._form', ['department' => $department])
        </form>
    </div>
</x-app-layout>
