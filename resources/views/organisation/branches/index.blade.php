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
<x-app-layout title="Branches">
    <x-page-header
        title="Branches"
        subtitle="Factories, mills or warehouses inside {{ app(\App\Support\CurrentCompany::class)->name() ?? 'a company' }}. Each branch holds its own departments."
    >
        <x-slot name="actions">
            @can('organisation.create')
                <a href="{{ route('organisation.branches.create') }}"
                   data-modal-form
                   data-modal-title="New branch"
                   data-modal-subtitle="Belongs to the active company and owns departments."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New branch
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('organisation._tabs')

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or code…"
                       class="field py-1.5" aria-label="Search branches">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('organisation.branches.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($branches->isEmpty())
            <x-empty
                title="No branches in this company"
                description="Add a mill, factory or warehouse to start placing departments."
                icon="building"
            >
                <x-slot name="action">
                    @can('organisation.create')
                        <a href="{{ route('organisation.branches.create') }}"
                           data-modal-form
                           data-modal-title="New branch"
                           data-modal-subtitle="Belongs to the active company and owns departments."
                           class="btn-primary">New branch</a>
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
                        <th>Address</th>
                        <th class="text-right">Departments</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($branches as $branch)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $branch->code }}</td>
                            <td class="font-semibold">{{ $branch->name }}</td>
                            <td class="text-surface-soft">{{ $branch->address ?: '—' }}</td>
                            <td class="num">{{ $branch->departments_count }}</td>
                            <td>
                                @if ($branch->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('organisation.update')
                                        <a href="{{ route('organisation.branches.edit', $branch) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $branch->name }}"
                                           data-modal-subtitle="Code changes only affect future documents."
                                           title="Edit {{ $branch->name }}"
                                           aria-label="Edit {{ $branch->name }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('organisation.delete')
                                        <form method="post" action="{{ route('organisation.branches.destroy', $branch) }}"
                                              data-confirm="Delete branch {{ $branch->name }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $branch->name }}"
                                                    aria-label="Delete {{ $branch->name }}"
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
                {{ $branches->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
