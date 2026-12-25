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
@php
    $tabs = [
        ['label' => 'Companies', 'route' => 'organisation.companies.index', 'pattern' => 'organisation.companies.*'],
        ['label' => 'Branches', 'route' => 'organisation.branches.index', 'pattern' => 'organisation.branches.*'],
        ['label' => 'Departments', 'route' => 'organisation.departments.index', 'pattern' => 'organisation.departments.*'],
        ['label' => 'Sections', 'route' => 'organisation.sections.index', 'pattern' => 'organisation.sections.*'],
    ];
@endphp

<nav class="mb-6 flex flex-wrap gap-1 rounded-lg border border-surface-line bg-surface-card p-1" aria-label="Organisation">
    @foreach ($tabs as $tab)
        @php($active = request()->routeIs($tab['pattern']))

        <a href="{{ route($tab['route']) }}"
           @class([
               'rounded-md px-3.5 py-2 text-sm font-semibold transition',
               'bg-brand-600/10 text-brand-700 dark:bg-brand-500/15 dark:text-brand-300' => $active,
               'text-surface-soft hover:bg-surface-muted hover:text-surface-ink' => ! $active,
           ])>
            {{ $tab['label'] }}
        </a>
    @endforeach
</nav>
