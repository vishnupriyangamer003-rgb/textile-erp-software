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
