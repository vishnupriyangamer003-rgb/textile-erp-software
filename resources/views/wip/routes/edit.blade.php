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
<x-app-layout title="Edit route {{ $productionRoute->code }}">
    <x-page-header
        title="Edit {{ $productionRoute->code }} — {{ $productionRoute->name }}"
        subtitle="Changes apply to orders created from now on. Orders that already copied this route keep their snapshot."
    >
        <x-slot name="actions">
            <a href="{{ route('wip.routes.show', $productionRoute) }}" class="btn-secondary">Back to route</a>
        </x-slot>
    </x-page-header>

    @include('wip._tabs')

    <div class="max-w-3xl">
        <x-card title="Route details">
            @include('wip.routes._form')
        </x-card>
    </div>
</x-app-layout>
