<x-app-layout title="New quality standard">
    <x-page-header
        title="New quality standard"
        subtitle="Define the criteria an inspection will be measured against, scoped to every product, a type, an item or one receipt."
    >
        <x-slot name="actions">
            <a href="{{ route('quality.standards.index') }}" class="btn-ghost">Back to standards</a>
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    @include('quality.standards._form')
</x-app-layout>
