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
<x-app-layout :title="'Edit '.$branch->name">
    <x-page-header title="Edit branch" subtitle="Code changes only affect future documents.">
        <x-slot name="actions">
            <a href="{{ route('organisation.branches.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('organisation.branches.update', $branch) }}">
            @csrf
            @method('PUT')
            @include('organisation.branches._form', ['branch' => $branch])
        </form>
    </div>
</x-app-layout>
