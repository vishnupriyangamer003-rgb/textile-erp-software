<x-app-layout :title="'Edit '.$attribute->name">
    <x-page-header title="Edit attribute" subtitle="Attributes already storing product values must be deactivated instead of deleted.">
        <x-slot name="actions">
            <a href="{{ route('masters.attributes.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.attributes.update', $attribute) }}">
            @csrf
            @method('PUT')
            @include('masters.attributes._form', ['attribute' => $attribute])
        </form>
    </div>
</x-app-layout>
