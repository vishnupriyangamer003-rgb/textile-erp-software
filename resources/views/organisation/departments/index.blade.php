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
<x-app-layout title="Departments">
    <x-page-header
        title="Departments"
        subtitle="Operating units inside a branch — weaving, dyeing, finishing, packing. Department is its own dimension, separate from stage and location."
    >
        <x-slot name="actions">
            @can('organisation.create')
                <a href="{{ route('organisation.departments.create') }}"
                   data-modal-form
                   data-modal-title="New department"
                   data-modal-subtitle="Departments run under a branch of the active company."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New department
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('organisation._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field py-1.5" aria-label="Search departments">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('organisation.departments.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($departments->isEmpty())
            <x-empty
                title="No departments yet"
                description="Add the operating units of your branch — later phases route work through them."
                icon="grid"
            >
                <x-slot name="action">
                    @can('organisation.create')
                        <a href="{{ route('organisation.departments.create') }}"
                           data-modal-form
                           data-modal-title="New department"
                           data-modal-subtitle="Departments run under a branch of the active company."
                           class="btn-primary">New department</a>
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
                        <th>Branch</th>
                        <th class="text-right">Sections</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $department->code }}</td>
                            <td class="font-semibold">{{ $department->name }}</td>
                            <td class="text-surface-soft">{{ $department->branch?->name ?: '—' }}</td>
                            <td class="num">{{ $department->sections_count }}</td>
                            <td>
                                @if ($department->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('organisation.update')
                                        <a href="{{ route('organisation.departments.edit', $department) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $department->name }}"
                                           data-modal-subtitle="Moving it to another branch keeps its sections attached."
                                           title="Edit {{ $department->name }}"
                                           aria-label="Edit {{ $department->name }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('organisation.delete')
                                        <form method="post" action="{{ route('organisation.departments.destroy', $department) }}"
                                              data-confirm="Delete department {{ $department->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $department->name }}"
                                                    aria-label="Delete {{ $department->name }}"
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
                {{ $departments->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
