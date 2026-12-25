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
<x-app-layout title="New goods receipt">
    <x-page-header
        title="New goods receipt (GRN)"
        subtitle="Record received, accepted, held, and rejected quantities with destination putaway allocations and optional packages."
    >
        <x-slot name="actions">
            <a href="{{ route('purchase.grns.index') }}" class="btn-secondary">Back to GRNs</a>
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    <form method="post" action="{{ route('purchase.grns.store') }}">
        @csrf
        @include('purchase.grns._form')
    </form>
</x-app-layout>
