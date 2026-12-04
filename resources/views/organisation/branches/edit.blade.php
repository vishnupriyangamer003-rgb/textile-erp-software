<x-app-layout :title="'Edit '.$branch->name">
    <x-page-header title="Edit branch" subtitle="Code changes only affect future documents.">
        <x-slot name="actions">
            <a href="{{ route('organisation.branches.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.branches.update', $branch) }}">
            @csrf
            @method('PUT')
            @include('organisation.branches._form', ['branch' => $branch])
        </form>
    </div>
</x-app-layout>
