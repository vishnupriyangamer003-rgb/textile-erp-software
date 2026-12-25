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
<x-app-layout title="New unit">
    <x-page-header title="New unit" subtitle="Unit codes are shared by every company in this installation.">
        <x-slot name="actions">
            <a href="{{ route('units.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('units.store') }}">
            @csrf
            @include('units._form')
        </form>
    </div>
</x-app-layout>
