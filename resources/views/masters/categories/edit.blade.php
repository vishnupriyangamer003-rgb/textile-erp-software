<x-app-layout :title="'Edit '.$category->name">
    <x-page-header title="Edit category" subtitle="Re-parenting cannot create a loop with sub-categories.">
        <x-slot name="actions">
            <a href="{{ route('masters.categories.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.categories.update', $category) }}">
            @csrf
            @method('PUT')
            @include('masters.categories._form', ['category' => $category])
        </form>
    </div>
</x-app-layout>
