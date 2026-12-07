<x-app-layout title="Edit {{ $standard->code }}">
    <x-page-header
        title="Edit {{ $standard->code }}"
        subtitle="Editing a criterion never rewrites a past inspection: every reading snapshotted its band at the time."
    >
        <x-slot name="actions">
            <a href="{{ route('quality.standards.show', $standard) }}" class="btn-ghost">Back to standard</a>
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    @include('quality.standards._form')
</x-app-layout>
