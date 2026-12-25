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
<x-app-layout :title="'Company Logins & Access · ' . $company->name">
    <x-page-header
        :title="'Company Logins & Access · ' . $company->name"
        :subtitle="'Every sign-in that belongs to ' . $company->name . ' — create one, fix a typo, reset a lost password, change a role, block somebody, or force a password change. Every action asks for a reason and is written to the audit log.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.studio.show', ['company' => $company, 'tab' => 'users']) }}" class="btn-secondary">Software Studio</a>
                <a href="{{ route('superadmin.index') }}" class="btn-ghost">All companies</a>
            </div>
        </x-slot>
    </x-page-header>

    @if ($errors->any())
        <ul class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    @include('superadmin.partials.users-access', ['studioTab' => null])
</x-app-layout>
