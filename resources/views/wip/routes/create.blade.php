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
<x-app-layout title="New production route">
    <x-page-header
        title="New production route"
        subtitle="A route is the stage sequence an order walks. Orders snapshot it at creation, so later edits only affect future orders."
    >
        <x-slot name="actions">
            <a href="{{ route('wip.routes.index') }}" class="btn-secondary">All routes</a>
        </x-slot>
    </x-page-header>

    @include('wip._tabs')

    <div class="max-w-3xl">
        <x-card title="Route details">
            @include('wip.routes._form', ['productionRoute' => new \App\Models\ProductionRoute()])
        </x-card>
    </div>
</x-app-layout>
