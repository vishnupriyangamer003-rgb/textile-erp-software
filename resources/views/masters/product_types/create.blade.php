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
<x-app-layout title="New product type">
    <x-page-header title="New product type" subtitle="Product types belong to the active company.">
        <x-slot name="actions">
            <a href="{{ route('masters.product-types.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('masters._tabs')

    <div class="max-w-3xl" data-modal-content>
        <form method="post" action="{{ route('masters.product-types.store') }}">
            @csrf
            @include('masters.product_types._form')
        </form>
    </div>
</x-app-layout>
