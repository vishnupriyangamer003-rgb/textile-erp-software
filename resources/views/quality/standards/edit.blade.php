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
