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
<x-app-layout :title="'Edit '.$department->name">
    <x-page-header title="Edit department" subtitle="Moving it to another branch keeps its sections attached.">
        <x-slot name="actions">
            <a href="{{ route('organisation.departments.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.departments.update', $department) }}">
            @csrf
            @method('PUT')
            @include('organisation.departments._form', ['department' => $department])
        </form>
    </div>
</x-app-layout>
