<x-app-layout title="New staff member">
    <x-page-header title="New staff member" subtitle="Floor workers don't need a software login — link one only if they sign in.">
        <x-slot name="actions">
            <a href="{{ route('staff.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('staff.store') }}">
            @csrf
            @include('staff._form')
        </form>
    </div>
</x-app-layout>
