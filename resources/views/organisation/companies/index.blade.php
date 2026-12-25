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
<x-app-layout title="Companies">
    <x-page-header
        title="Companies"
        subtitle="The root of the organisation tree. Branches, departments and sections hang off a company."
    >
        <x-slot name="actions">
            @can('organisation.create')
                <a href="{{ route('organisation.companies.create') }}"
                   data-modal-form
                   data-modal-title="New company"
                   data-modal-subtitle="A company owns branches, departments and sections."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New company
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('organisation._tabs')

    {{-- Active scope indicator + switcher --}}
    @if (app(\App\Support\CurrentCompany::class)->isSet())
        <div class="mb-5 flex flex-wrap items-center gap-3">
            <form method="post" action="{{ route('organisation.switch-company') }}" class="flex items-center gap-2">
                @csrf
                <label for="company_id" class="text-sm font-semibold text-surface-soft">Active scope</label>
                <select name="company_id" id="company_id" class="field w-auto max-w-xs py-1.5"
                        onchange="this.form.submit()" @can('organisation.update') @else disabled @endcan>
                    @foreach (\App\Models\Company::query()->active()->orderBy('name')->get() as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $currentCompanyId)>
                            {{ $option->name }} ({{ $option->code }})
                        </option>
                    @endforeach
                </select>
            </form>
            <span class="pill pill-info">Branches, departments & sections below are scoped to this company</span>
        </div>
    @endif

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field py-1.5" aria-label="Search companies">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('organisation.companies.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($companies->isEmpty())
            <x-empty
                title="No companies yet"
                description="Create your first company to unlock branches, departments and sections."
                icon="building"
            >
                <x-slot name="action">
                    @can('organisation.create')
                        <a href="{{ route('organisation.companies.create') }}"
                           data-modal-form
                           data-modal-title="New company"
                           data-modal-subtitle="A company owns branches, departments and sections."
                           class="btn-primary">New company</a>
                    @endcan
                </x-slot>
            </x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Contact</th>
                        <th class="text-right">Branches</th>
                        <th class="text-right">Departments</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($companies as $company)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $company->code }}</td>
                            <td class="font-semibold">
                                {{ $company->name }}
                                @if ($company->id === $currentCompanyId)
                                    <span class="pill pill-info ms-1">active scope</span>
                                @endif
                            </td>
                            <td class="text-surface-soft">
                                {{ $company->email ?: '—' }}
                                @if ($company->phone)<span class="block text-xs">{{ $company->phone }}</span>@endif
                            </td>
                            <td class="num">{{ $company->branches_count }}</td>
                            <td class="num">{{ $company->departments_count }}</td>
                            <td>
                                @if ($company->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('organisation.update')
                                        <a href="{{ route('organisation.companies.edit', $company) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $company->name }}"
                                           data-modal-subtitle="Code changes only affect future documents."
                                           title="Edit {{ $company->name }}"
                                           aria-label="Edit {{ $company->name }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('organisation.delete')
                                        <form method="post" action="{{ route('organisation.companies.destroy', $company) }}"
                                              data-confirm="Delete {{ $company->name }}? This cannot be undone.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $company->name }}"
                                                    aria-label="Delete {{ $company->name }}"
                                                    class="btn-icon-danger">
                                                <x-icon name="trash" :size="16" />
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-surface-line px-4 py-3">
                {{ $companies->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
