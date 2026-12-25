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
<x-app-layout :title="'Print Templates · ' . $company->name">
    <x-page-header
        :title="'Printable Document Studio · ' . $company->name"
        :subtitle="'Pick one of the 4 presets, flip the paper / QR / signature / batch toggles, and watch the real printout update live on the right. Quantity-only documents — never prices.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.studio.show', ['company' => $company, 'tab' => 'templates']) }}" class="btn-secondary">Software Studio</a>
                <a href="{{ route('superadmin.show', $company) }}" class="btn-secondary">Control plane</a>
            </div>
        </x-slot>
    </x-page-header>

    @include('superadmin.partials.templates-editor', ['templateAudits' => $audits, 'studioTab' => null])
</x-app-layout>
