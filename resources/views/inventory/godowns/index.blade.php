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
<x-app-layout title="Inventory — godowns">
    <x-page-header
        title="Godowns & locations"
        subtitle="The stock address every movement is posted to: godown → bin/rack. Company-scoped — you only see your own stores."
    >
        <x-slot name="actions">
            @can('inventory.create')
                <a href="{{ route('inventory.godowns.create') }}"
                   data-modal-form
                   data-modal-title="New godown"
                   data-modal-subtitle="A warehouse or store — the root of every stock address."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New godown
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
                <input type="search" name="q" value="{{ $term }}" placeholder="Search code or name…"
                       class="field py-1.5" aria-label="Search godowns">
                <button type="submit" class="btn-secondary">Search</button>
                @if ($term !== '')
                    <a href="{{ route('inventory.godowns.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($godowns->isEmpty())
            <x-empty
                title="No godowns yet"
                description="Create your first warehouse, then add bins/racks inside it — every stock movement needs this address."
                icon="box"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Locations</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($godowns as $godown)
                        <tr>
                            <td class="font-mono text-xs font-semibold text-surface-soft">{{ $godown->code }}</td>
                            <td class="font-semibold">{{ $godown->name }}</td>
                            <td>{{ $godown->locations_count }}</td>
                            <td>
                                @if ($godown->is_active)
                                    <span class="pill pill-success">Active</span>
                                @else
                                    <span class="pill pill-neutral">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('inventory.update')
                                        <a href="{{ route('inventory.godowns.edit', $godown) }}"
                                           data-modal-form
                                           data-modal-title="Edit {{ $godown->code }}"
                                           data-modal-subtitle="Company-scoped warehouse."
                                           title="Edit {{ $godown->code }}"
                                           aria-label="Edit {{ $godown->code }}"
                                           class="btn-icon">
                                            <x-icon name="pencil" :size="16" />
                                        </a>
                                    @endcan
                                    @can('inventory.adjust')
                                        <form method="post" action="{{ route('inventory.godowns.destroy', $godown) }}"
                                              data-confirm="Delete godown {{ $godown->code }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Delete {{ $godown->code }}"
                                                    aria-label="Delete {{ $godown->code }}"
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

    {{-- ---------------------------------------------- locations per godown --}}
    @foreach ($godowns as $godown)
        <div class="mt-6">
            <x-card>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-bold text-surface-ink">
                            {{ $godown->code }} — {{ $godown->name }}
                            <span class="ml-2 text-xs font-normal text-surface-soft">bins & racks</span>
                        </h3>
                        <p class="mt-1 text-xs text-surface-soft">
                            Locations are optional — a movement may sit at the godown level with no bin.
                        </p>
                    </div>

                    @can('inventory.create')
                        <form method="post" action="{{ route('inventory.godowns.locations.store', $godown) }}"
                              class="flex flex-wrap items-end gap-2">
                            @csrf
                            <div>
                                <label class="input-label" for="code-{{ $godown->id }}">Code</label>
                                <input id="code-{{ $godown->id }}" name="code" value="{{ old('code') }}"
                                       class="field py-1.5" placeholder="A-01" required>
                            </div>
                            <div>
                                <label class="input-label" for="name-{{ $godown->id }}">Name</label>
                                <input id="name-{{ $godown->id }}" name="name" value="{{ old('name') }}"
                                       class="field py-1.5" placeholder="Rack A1" required>
                            </div>
                            <button type="submit" class="btn-secondary">Add location</button>
                        </form>
                    @endcan
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Status</th>
                            <th class="text-right">Actions</th>
                        </tr>
                        </thead>
                        <tbody>
                        @forelse ($godown->locations as $location)
                            <tr>
                                <td>
                                    @can('inventory.update')
                                        <input form="lf-{{ $location->id }}" name="code" value="{{ old('code', $location->code) }}"
                                               class="field py-1 font-mono text-xs" aria-label="Location code">
                                    @else
                                        <span class="font-mono text-xs font-semibold">{{ $location->code }}</span>
                                    @endcan
                                </td>
                                <td>
                                    @can('inventory.update')
                                        <input form="lf-{{ $location->id }}" name="name" value="{{ old('name', $location->name) }}"
                                               class="field py-1" aria-label="Location name">
                                    @else
                                        {{ $location->name }}
                                    @endcan
                                </td>
                                <td>
                                    @if ($location->is_active)
                                        <span class="pill pill-success">Active</span>
                                    @else
                                        <span class="pill pill-neutral">Inactive</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        @can('inventory.update')
                                            {{-- inputs above bind to this form (gotcha: never wrap <tr> in <form>) --}}
                                            <form id="lf-{{ $location->id }}" method="post"
                                                  action="{{ route('inventory.locations.update', $location) }}">
                                                @csrf
                                                @method('PUT')
                                                <button type="submit"
                                                        title="Save {{ $location->code }}"
                                                        aria-label="Save {{ $location->code }}"
                                                        class="btn-icon">
                                                    <x-icon name="check" :size="16" />
                                                </button>
                                            </form>
                                        @endcan
                                        @can('inventory.adjust')
                                            <form method="post" action="{{ route('inventory.locations.destroy', $location) }}"
                                                  data-confirm="Delete location {{ $location->code }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        title="Delete {{ $location->code }}"
                                                        aria-label="Delete {{ $location->code }}"
                                                        class="btn-icon-danger">
                                                    <x-icon name="trash" :size="16" />
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-5 text-center text-sm text-surface-soft">
                                    No bins or racks yet — stock can still sit at the godown level.
                                </td>
                            </tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
    @endforeach
</x-app-layout>
