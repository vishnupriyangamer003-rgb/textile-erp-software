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
<x-app-layout title="Edit {{ $staff->code }}">
    <x-page-header title="Edit {{ $staff->name }}" subtitle="Profile and optional login link — payroll and expenses live on the detail page.">
        <x-slot name="actions">
            <a href="{{ route('staff.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('staff.update', $staff) }}">
            @csrf
            @method('PUT')
            @include('staff._form')
        </form>
    </div>
</x-app-layout>
