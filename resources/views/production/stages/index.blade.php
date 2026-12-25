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
<x-app-layout title="Production stages">
    <x-page-header
        title="Production stages"
        subtitle="Configured stages are snapshotted onto every new manufacturing order. Editing or deleting a stage never alters in-flight orders."
    >
        <x-slot name="actions">
            <a href="{{ route('production.orders.index') }}" class="btn-secondary">Manufacturing orders</a>
        </x-slot>
    </x-page-header>

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        A <x-help-tip term="Stage" /> is one step of the manufacturing route — each new order snapshots the current list, so later edits only touch future orders.
    </p>

    @include('production._tabs')

    <x-list-search :term="$term" placeholder="Search stage name or code…" label="Search production stages" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-card title="Configured stages" :pad="false">
                @if ($stages->isEmpty() && $term !== '')
                    <x-empty
                        title="No stages match '{{ $term }}'"
                        description="Check the spelling, or clear the search to see every stage."
                        icon="search"
                    />
                @elseif ($stages->isEmpty())
                    <x-empty
                        title="No custom stages configured"
                        description="New orders fall back to a default single 'Production' stage until you define stages here."
                        icon="route"
                    />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Code</th>
                                <th>Name</th>
                                <th>Department</th>
                                <th class="text-right">Order</th>
                                <th class="text-right">Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($stages as $stage)
                                @php($formId = 'stage-form-'.$stage->id)
                                <tr>
                                    <td class="min-w-[110px]">
                                        @can('production.update')
                                            <input type="text" form="{{ $formId }}" name="code" value="{{ $stage->code }}"
                                                   class="field py-1 font-mono text-xs uppercase" required aria-label="Stage code">
                                        @else
                                            <span class="font-mono text-xs font-semibold">{{ $stage->code }}</span>
                                        @endcan
                                    </td>
                                    <td class="min-w-[170px]">
                                        @can('production.update')
                                            <input type="text" form="{{ $formId }}" name="name" value="{{ $stage->name }}"
                                                   class="field py-1 text-xs" required aria-label="Stage name">
                                        @else
                                            <span class="font-semibold">{{ $stage->name }}</span>
                                        @endcan
                                    </td>
                                    <td class="min-w-[160px]">
                                        @can('production.update')
                                            <select form="{{ $formId }}" name="department_id" class="field py-1 text-xs" aria-label="Department">
                                                <option value="">Any department</option>
                                                @foreach ($departments as $department)
                                                    <option value="{{ $department->id }}" @selected($stage->department_id === $department->id)>
                                                        {{ $department->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        @else
                                            <span class="text-surface-soft">{{ $stage->department?->name ?? 'Any' }}</span>
                                        @endcan
                                    </td>
                                    <td class="w-24">
                                        @can('production.update')
                                            <input type="number" form="{{ $formId }}" name="sort_order" value="{{ $stage->sort_order }}"
                                                   min="0" max="1000" class="field py-1 text-right font-mono text-xs" required aria-label="Sort order">
                                        @else
                                            <span class="num">{{ $stage->sort_order }}</span>
                                        @endcan
                                    </td>
                                    <td>
                                        <div class="flex items-center justify-end gap-1.5">
                                            @can('production.update')
                                                <form id="{{ $formId }}" method="post" action="{{ route('production.stages.update', $stage) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <button type="submit" class="btn-secondary py-1 text-xs">Save</button>
                                                </form>
                                            @endcan

                                            @can('production.delete')
                                                <form method="post" action="{{ route('production.stages.destroy', $stage) }}"
                                                      data-confirm="Delete stage {{ $stage->name }}? Existing orders retain their snapshot.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            title="Delete {{ $stage->name }}"
                                                            aria-label="Delete {{ $stage->name }}"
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
        </div>

        <div>
            @can('production.create')
                <x-card title="Add stage">
                    <form method="post" action="{{ route('production.stages.store') }}" class="space-y-4">
                        @csrf
                        <x-text-field label="Code" name="code" required placeholder="WEAV"
                                      hint="Uppercase, unique per company." />
                        <x-text-field label="Name" name="name" required placeholder="Weaving" />
                        <div>
                            <label for="new_stage_department_id" class="field-label">Department (optional)</label>
                            <select id="new_stage_department_id" name="department_id" class="field">
                                <option value="">Any department</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->code }} — {{ $department->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-text-field label="Sort order" name="sort_order" type="number" min="0" max="1000" value="10" required />
                        <button type="submit" class="btn-primary w-full">Add stage</button>
                    </form>
                </x-card>
            @endcan
        </div>
    </div>
</x-app-layout>
