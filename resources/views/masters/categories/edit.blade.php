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
<x-app-layout :title="'Edit '.$category->name">
    <x-page-header title="Edit category" subtitle="Re-parenting cannot create a loop with sub-categories.">
        <x-slot name="actions">
            <a href="{{ route('masters.categories.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.categories.update', $category) }}">
            @csrf
            @method('PUT')
            @include('masters.categories._form', ['category' => $category])
        </form>
    </div>
</x-app-layout>
