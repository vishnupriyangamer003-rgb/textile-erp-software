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
<x-app-layout title="Staff">
    <x-page-header
        title="Staff"
        subtitle="Everyone who works at the mill — profile, monthly payroll and day-to-day expenses. Company-scoped: you only see your own company's people."
    >
        <x-slot name="actions">
            @if ($isSuperAdmin)
                <div class="flex items-center gap-1 rounded-xl border border-surface-line bg-surface p-1"
                     role="group" aria-label="Company scope">
                    <a href="{{ route('staff.index') }}"
                       @class(['btn-ghost px-3 py-1 text-xs font-semibold', 'bg-surface-raised shadow' => $scope === 'company'])">
                        This company
                    </a>
                    <a href="{{ route('staff.index', ['scope' => 'all']) }}"
                       @class(['btn-ghost px-3 py-1 text-xs font-semibold', 'bg-surface-raised shadow' => $scope === 'all'])">
                        All companies
                    </a>
                </div>
            @endif

            <a href="{{ route('staff.salaries.index') }}" class="btn-secondary">
                Monthly salaries
            </a>

            @can('staff.create')
                <a href="{{ route('staff.create') }}"
                   data-modal-form
                   data-modal-title="New staff member"
                   data-modal-subtitle="Floor workers don't need a software login — link one only if they sign in."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New staff
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @if ($errors->any())
        <ul class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ $term }}" placeholder="Search code, name, designation, phone…"
                       class="field py-1.5" aria-label="Search staff">
                <button type="submit" class="btn-secondary">Search</button>
                @if ($term !== '')
                    <a href="{{ route('staff.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($staff->isEmpty())
            <x-empty
                title="No staff yet"
                description="Add the people who work at the mill — floor workers can be tracked without a software login."
                icon="user"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        @if ($scope === 'all')
                            <th>Company</th>
                        @endif
                        <th>Designation</th>
                        <th>Phone</th>
                        <th>Login</th>
                        <th>Payroll</th>
                        <th>Expenses</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($staff as $person)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $person->code }}</td>
                            <td class="font-semibold">
                                <a href="{{ route('staff.show', $person) }}" class="hover:underline">
                                    {{ $person->name }}
                                </a>
                            </td>
                            @if ($scope === 'all')
                                <td class="text-sm">{{ $person->company?->name ?? '—' }}</td>
                            @endif
                            <td>{{ $person->designation ?? '—' }}</td>
                            <td class="text-sm">{{ $person->phone ?? '—' }}</td>
                            <td class="text-sm">
                                @if ($person->user)
                                    <span class="pill pill-success">Linked</span>
                                    <span class="ml-1 text-xs text-surface-soft">{{ $person->user->name }}</span>
                                @else
                                    <span class="pill pill-neutral">No login</span>
                                @endif
                            </td>
                            <td class="text-sm">{{ $person->salaries_count }}</td>
                            <td class="text-sm">{{ $person->expenses_count }}</td>
                            <td>
                                @if ($person->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('staff.update')
                                        <a href="{{ route('staff.edit', $person) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $person->code }}"
                                           data-modal-subtitle="Profile and optional login link."
                                           title="Edit {{ $person->name }}"
                                           aria-label="Edit {{ $person->name }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('staff.delete')
                                        <form method="post" action="{{ route('staff.destroy', $person) }}"
                                              data-confirm="Delete {{ $person->name }}? Staff with pay history are deactivated instead.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $person->name }}"
                                                    aria-label="Delete {{ $person->name }}"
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
        @endif
    </x-card>
</x-app-layout>
