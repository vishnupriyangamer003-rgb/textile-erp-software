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
<x-app-layout :title="'Edit '.$company->name">
    <x-page-header
        :title="'Edit '.$company->name"
        subtitle="Codes are referenced by existing documents — changing one only affects future documents."
    >
        <x-slot name="actions">
            <a href="{{ route('organisation.companies.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.companies.update', $company) }}">
            @csrf
            @method('PUT')
            @include('organisation.companies._form', ['company' => $company])
        </form>
    </div>
</x-app-layout>
