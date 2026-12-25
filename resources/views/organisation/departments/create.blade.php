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
<x-app-layout title="New department">
    <x-page-header title="New department" subtitle="Departments run under a branch of the active company.">
        <x-slot name="actions">
            <a href="{{ route('organisation.departments.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.departments.store') }}">
            @csrf
            @include('organisation.departments._form')
        </form>
    </div>
</x-app-layout>
