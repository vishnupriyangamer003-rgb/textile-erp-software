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
{{--
    Shared party list (PLAN Phase 2 task 2.5).
    One table, one search form, one empty state — reused by suppliers and
    customers. Caller passes a `$party` config array plus the paginated rows:

        @include('masters.partials.party-index', ['party' => [
            'title'       => 'Suppliers',
            'subtitle'    => 'Vendors you buy … from.',
            'routeBase'   => 'masters.suppliers',
            'singular'    => 'supplier',
            'items'       => $suppliers,
            'icon'        => 'cart',
            'emptyTitle'  => 'No suppliers yet',
            'emptyBody'   => '…',
            'emptyAction' => 'New supplier',
        ]])
--}}
@php
    $items = $party['items'];
    $routeBase = $party['routeBase'];
    $singular = $party['singular'];
    $icon = $party['icon'] ?? 'tag';
    $emptyTitle = $party['emptyTitle'] ?? 'Nothing here yet';
    $emptyBody = $party['emptyBody'] ?? null;
    $emptyAction = $party['emptyAction'] ?? 'New record';
@endphp

<x-page-header :title="$party['title']" :subtitle="$party['subtitle'] ?? null">
    <x-slot name="actions">
        @can('masters.create')
            <a href="{{ route($routeBase.'.create') }}"
               data-modal-form
               data-modal-title="{{ $emptyAction }}"
               data-modal-subtitle="Records belong to the active company."
               class="btn-primary">
                <x-icon name="plus" :size="16" /> {{ $emptyAction }}
            </a>
        @endcan
    </x-slot>
</x-page-header>

@include('masters._tabs')

<x-card :pad="false">
    <div class="border-b border-surface-line p-4">
        <form method="get" class="flex max-w-sm items-center gap-2">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, code or contact…"
                   class="field py-1.5" aria-label="Search {{ $party['title'] }}">
            <button type="submit" class="btn-secondary">Search</button>
            @if (request('q'))
                <a href="{{ route($routeBase.'.index') }}" class="btn-ghost">Clear</a>
            @endif
        </form>
    </div>

    @if ($items->isEmpty())
        <x-empty :title="$emptyTitle" :description="$emptyBody" :icon="$icon">
            <x-slot name="action">
                @can('masters.create')
                    <a href="{{ route($routeBase.'.create') }}"
                       data-modal-form
                       data-modal-title="{{ $emptyAction }}"
                       data-modal-subtitle="Records belong to the active company."
                       class="btn-primary">{{ $emptyAction }}</a>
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
                    <th>Location</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($items as $record)
                    <tr>
                        <td class="font-mono text-xs font-semibold text-surface-soft">{{ $record->code }}</td>
                        <td class="font-semibold">{{ $record->name }}</td>
                        <td class="text-surface-soft">
                            {{ $record->contact_person ?: '—' }}
                            @if ($record->phone)
                                <span class="block text-xs">{{ $record->phone }}</span>
                            @endif
                        </td>
                        <td class="text-surface-soft">{{ $record->addressLine() ?: '—' }}</td>
                        <td>
                            @if ($record->is_active)
                                <span class="pill pill-success">Active</span>
                            @else
                                <span class="pill pill-neutral">Inactive</span>
                            @endif
                        </td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                @can('masters.update')
                                    <a href="{{ route($routeBase.'.edit', $record) }}"
                                       data-modal-form
                                       data-modal-title="Edit {{ $record->name }}"
                                       data-modal-subtitle="Update contact, address, and operational details."
                                       title="Edit {{ $record->name }}"
                                       aria-label="Edit {{ $record->name }}"
                                       class="btn-icon">
                                        <x-icon name="pencil" :size="16" />
                                    </a>
                                @endcan
                                @can('masters.delete')
                                    <form method="post" action="{{ route($routeBase.'.destroy', $record) }}"
                                          data-confirm="Delete {{ $record->name }}?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                title="Delete {{ $record->name }}"
                                                aria-label="Delete {{ $record->name }}"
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
            {{ $items->links() }}
        </div>
    @endif
</x-card>
