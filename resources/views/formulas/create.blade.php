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
<x-app-layout title="New formula">
    <x-page-header
        title="New formula"
        subtitle="Define the expression, its variables, conditional overrides and the test cases approval must pass."
    >
        <x-slot name="actions">
            <a href="{{ route('formulas.index') }}" class="btn-secondary">Back to list</a>
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    <form method="post" action="{{ route('formulas.store') }}">
        @csrf
        @include('formulas._form')
    </form>
</x-app-layout>
