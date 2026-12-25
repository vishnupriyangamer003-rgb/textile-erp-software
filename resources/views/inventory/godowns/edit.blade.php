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
<x-app-layout title="Edit godown">
    <x-page-header title="Edit {{ $godown->code }}" subtitle="Codes are unique inside the company. A godown with stock history can only be deactivated, never deleted.">
        <x-slot name="actions">
            <a href="{{ route('inventory.godowns.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('inventory.godowns.update', $godown) }}">
            @csrf
            @method('PUT')
            @include('inventory.godowns._form')
        </form>
    </div>
</x-app-layout>
