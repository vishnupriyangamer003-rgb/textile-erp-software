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
    $enabledModules = collect($controls['modules'] ?? [])->where('is_enabled', true)->count();
    $totalModules = count($controls['modules'] ?? []);

    $tabs = [
        [
            'key' => 'overview',
            'label' => 'Overview & Mode',
            'icon' => 'shield',
            'badge' => null,
        ],
        [
            'key' => 'modules',
            'label' => 'Modules & Limits',
            'icon' => 'sliders',
            'badge' => "{$enabledModules}/{$totalModules}",
        ],
        [
            'key' => 'branding',
            'label' => 'Branding & Studio',
            'icon' => 'sparkles',
            'badge' => $widgets->isNotEmpty() ? (string) $widgets->count() : null,
        ],
        [
            'key' => 'menus',
            'label' => 'Menus & Fields',
            'icon' => 'menu',
            'badge' => ($menus->count() + $fields->count()) > 0 ? (string) ($menus->count() + $fields->count()) : null,
        ],
        [
            'key' => 'products',
            'label' => 'Products & Controls',
            'icon' => 'tag',
            'badge' => $companyProducts->isNotEmpty() ? (string) $companyProducts->count() : null,
        ],
        [
            'key' => 'templates',
            'label' => 'Print Templates',
            'icon' => 'receipt',
            'badge' => $templates->isNotEmpty() ? (string) $templates->count() : null,
        ],
        [
            'key' => 'users',
            'label' => 'Users & Access',
            'icon' => 'user',
            'badge' => (string) ($loginSummary['total'] ?? 0),
        ],
        [
            'key' => 'database',
            'label' => 'Database & Backups',
            'icon' => 'cog',
            'badge' => $trashBackups->isNotEmpty() ? (string) $trashBackups->count() : null,
        ],
        [
            'key' => 'theme',
            'label' => 'Theme & Layout',
            'icon' => 'sparkles',
            'badge' => $uiTheme !== null ? 'on' : null,
        ],
    ];
@endphp

<x-app-layout :title="'Software Studio · ' . $company->name">
    <x-page-header
        :title="'Software Studio · ' . $company->name"
        :subtitle="'Unified e-commerce style company control hub for ' . $company->name . ' (' . $company->code . ') — every change is recorded in the platform activity log.'"
    >
        <x-slot name="actions">
            <div class="flex flex-wrap items-center gap-2">
                @if ($allCompanies->count() > 1)
                    <label for="studio-company-switcher" class="sr-only">Switch company</label>
                    <select id="studio-company-switcher"
                            class="field !w-auto min-w-[180px] !py-1.5 text-sm font-medium"
                            onchange="if (this.value) window.location.href = this.value;">
                        @foreach ($allCompanies as $item)
                            <option value="{{ route('superadmin.studio.show', ['company' => $item, 'tab' => $activeTab]) }}"
                                    @selected($item->id === $company->id)>
                                {{ $item->name }} ({{ $item->code }})
                            </option>
                        @endforeach
                    </select>
                @endif

                <a href="{{ route('superadmin.index') }}" class="btn-secondary">All companies</a>
            </div>
        </x-slot>
    </x-page-header>

    {{-- Top Chip-Style Tab Bar (e-com admin navigation) --}}
    <nav id="studio-tab-bar" aria-label="Software Studio sections"
         class="mb-6 flex flex-wrap items-center gap-2 rounded-2xl border border-surface-line bg-surface-card p-2 shadow-sm">
        @foreach ($tabs as $tab)
            @php($isCurrent = $activeTab === $tab['key'])
            <a href="{{ route('superadmin.studio.show', ['company' => $company, 'tab' => $tab['key']]) }}"
               @class([
                   'inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-xs font-semibold transition-all duration-150 whitespace-nowrap',
                   'studio-tab-active shadow-sm' => $isCurrent,
                   'bg-surface-muted/65 text-surface-ink hover:bg-surface-muted hover:text-brand-600' => ! $isCurrent,
               ])
               @if ($isCurrent) aria-current="page" @endif>
                <x-icon :name="$tab['icon']" :size="15" />
                <span>{{ $tab['label'] }}</span>
                @if ($tab['badge'] !== null)
                    <span @class([
                        'rounded-full px-1.5 py-0.5 text-[10px] font-bold leading-none',
                        'bg-white/20 text-white' => $isCurrent,
                        'bg-surface-card text-surface-soft border border-surface-line' => ! $isCurrent,
                    ])>{{ $tab['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    @if ($errors->any())
        <div class="mb-6 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @switch($activeTab)
        @case('overview')
            @include('superadmin.partials.overview-mode', ['studioTab' => 'overview'])
            @break

        @case('modules')
            @include('superadmin.partials.modules-limits', ['studioTab' => 'modules'])
            @break

        @case('branding')
            @include('superadmin.partials.branding-widgets', ['studioTab' => 'branding'])
            @break

        @case('menus')
            @include('superadmin.partials.menus-fields', ['studioTab' => 'menus'])
            @break

        @case('products')
            @include('superadmin.partials.products-controls', ['studioTab' => 'products'])
            @break

        @case('templates')
            @include('superadmin.partials.templates-editor', ['studioTab' => 'templates', 'templateAudits' => $templateAudits])
            @break

        @case('users')
            @include('superadmin.partials.users-access', [
                'studioTab' => 'users',
                'controls' => $userControls,
                'summary' => $loginSummary,
            ])
            @break

        @case('database')
            @include('superadmin.partials.database-backups', ['studioTab' => 'database'])
            @break

        @case('theme')
            @include('superadmin.partials.theme-dashboard', ['studioTab' => 'theme'])
            @break
    @endswitch
</x-app-layout>
