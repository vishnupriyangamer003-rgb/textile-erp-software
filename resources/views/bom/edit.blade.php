<x-app-layout :title="'Edit '.$bom->code.' v'.$version->version_no">
    <x-page-header
        :title="'Edit '.$bom->code.' v'.$version->version_no"
        subtitle="Draft versions are editable. Approving locks this version — later changes clone a new draft."
    >
        <x-slot name="actions">
            <a href="{{ route('bom.show', ['bom' => $bom, 'version' => $version->id]) }}" class="btn-secondary">Back to BOM</a>
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    <form method="post" action="{{ route('bom.versions.update', [$bom, $version]) }}">
        @csrf
        @method('PUT')
        @include('bom._form')
    </form>
</x-app-layout>
