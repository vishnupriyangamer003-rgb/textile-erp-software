<x-app-layout :title="'Edit '.$unit->code">
    <x-page-header title="Edit unit" subtitle="Unit codes are shared by every company in this installation.">
        <x-slot name="actions">
            <a href="{{ route('units.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('units.update', $unit) }}">
            @csrf
            @method('PUT')
            @include('units._form', ['unit' => $unit])
        </form>
    </div>
</x-app-layout>
