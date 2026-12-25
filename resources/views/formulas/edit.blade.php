{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
<x-app-layout :title="'Edit '.$formula->code.' v'.$version->version_no">
    <x-page-header
        :title="'Edit '.$formula->code.' v'.$version->version_no"
        subtitle="Draft versions are editable. Approving locks this version — later changes clone a new draft."
    >
        <x-slot name="actions">
            <a href="{{ route('formulas.show', ['formula' => $formula, 'version' => $version->id]) }}" class="btn-secondary">Back to formula</a>
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    <form method="post" action="{{ route('formulas.versions.update', [$formula, $version]) }}">
        @csrf
        @method('PUT')
        @include('formulas._form')
    </form>
</x-app-layout>
