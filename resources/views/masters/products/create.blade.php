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
<x-app-layout title="New product">
    <x-page-header title="New product" subtitle="Products belong to the active company; variants can be generated after saving.">
        <x-slot name="actions">
            <a href="{{ route('masters.products.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-4xl" data-modal-content>
        <form method="post" action="{{ route('masters.products.store') }}">
            @csrf
            @include('masters.products._form')
        </form>
    </div>
</x-app-layout>
