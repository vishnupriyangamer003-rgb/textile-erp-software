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
<x-app-layout title="New company">
    <x-page-header
        title="New company"
        subtitle="A company owns branches, departments and sections, and scopes every document in the system."
    >
        <x-slot name="actions">
            <a href="{{ route('organisation.companies.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.companies.store') }}">
            @csrf
            @include('organisation.companies._form')
        </form>
    </div>
</x-app-layout>
