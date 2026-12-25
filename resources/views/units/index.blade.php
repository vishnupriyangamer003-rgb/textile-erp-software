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
<x-app-layout title="Units & packaging">
    <x-page-header
        title="Unit catalogue"
        subtitle="The global measurement vocabulary (weight, length, area, volume, count, textile families) plus the non-convertible package types — shared by every company."
    >
        <x-slot name="actions">
            @can('units.create')
                <a href="{{ route('units.create') }}"
                   data-modal-form
                   data-modal-title="New unit"
                   data-modal-subtitle="Unit codes are unique across the whole installation."
                   class="btn-primary">
                    <x-icon name="plus" :size="16" /> New unit
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex max-w-sm items-center gap-2">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Search code or name…"
                       class="field py-1.5" aria-label="Search units">
                <button type="submit" class="btn-secondary">Search</button>
                @if (request('q'))
                    <a href="{{ route('units.index') }}" class="btn-ghost">Clear</a>
                @endif
            </form>
        </div>

        @if ($categories->isEmpty())
            <x-empty
                title="No units found"
                description="Units are seeded from the documentation's catalogue — clear the search to see them."
                icon="ruler"
            />
        @else
            @foreach ($categories as $category)
                <div class="border-b border-surface-line last:border-b-0">
                    <div class="flex items-center gap-3 px-4 pt-4">
                        <h3 class="text-sm font-bold text-surface-ink">{{ $category->name }}</h3>
                        <span class="font-mono text-[11px] text-surface-soft">{{ $category->code }}</span>
                        @if (! $category->is_convertible)
                            <span class="pill pill-neutral">Not a measurement</span>
                        @endif
                        <span class="text-xs text-surface-soft">{{ $category->units->count() }} units</span>
                    </div>

                    @if ($category->units->isEmpty())
                        <p class="px-4 pb-4 pt-2 text-sm text-surface-soft">No units match this search.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="erp-table">
                                <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th>Symbol</th>
                                    <th>Base unit</th>
                                    <th>Status</th>
                                    <th class="text-right">Actions</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($category->units as $unit)
                                    <tr>
                                        <td class="font-mono text-xs font-semibold text-surface-soft">{{ $unit->code }}</td>
                                        <td class="font-semibold">{{ $unit->name }}</td>
                                        <td>{{ $unit->symbol ?: '—' }}</td>
                                        <td>
                                            @if ($unit->is_base)
                                                <span class="pill pill-success">Base</span>
                                            @else
                                                <span class="text-surface-soft">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($unit->is_active)
                                                <span class="pill pill-success">Active</span>
                                            @else
                                                <span class="pill pill-neutral">Inactive</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="flex items-center justify-end gap-1">
                                                @can('units.update')
                                                    <a href="{{ route('units.edit', $unit) }}"
                                                       data-modal-form
                                                       data-modal-title="Edit {{ $unit->code }}"
                                                       data-modal-subtitle="Codes are shared by every company."
                                                       title="Edit {{ $unit->code }}"
                                                       aria-label="Edit {{ $unit->code }}"
                                                       class="btn-icon">
                                                        <x-icon name="pencil" :size="16" />
                                                    </a>
                                                @endcan
                                                @can('units.delete')
                                                    <form method="post" action="{{ route('units.destroy', $unit) }}"
                                                          data-confirm="Delete unit {{ $unit->code }}?">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit"
                                                                title="Delete {{ $unit->code }}"
                                                                aria-label="Delete {{ $unit->code }}"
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
                </div>
            @endforeach
        @endif
    </x-card>

    {{-- ------------------------------------------------ conversions --}}
    <div class="mt-6">
        <x-card title="Conversion relationships">
            <p class="text-sm text-surface-soft">
                <x-help-tip term="Conversion" />
                A conversion only exists where a relationship row exists — and only inside one category
                (kg ↔ g yes, kg ↔ m never). Defining one writes both directions.
            </p>

            @if ($errors->any())
                <ul class="mt-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            @can('units.create')
                <form method="post" action="{{ route('units.conversions.store') }}" class="mt-5 border-t border-surface-line pt-5">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-4">
                        <div>
                            <label class="input-label" for="from_unit_id">From</label>
                            <select id="from_unit_id" name="from_unit_id" class="field" required>
                                <option value="">Choose a unit…</option>
                                @foreach ($unitGroups as $group)
                                    <optgroup label="{{ $group->name }}">
                                        @foreach ($group->units as $unit)
                                            <option value="{{ $unit->id }}" @selected((string) old('from_unit_id') === (string) $unit->id)>
                                                {{ $unit->code }} — {{ $unit->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="input-label" for="to_unit_id">To</label>
                            <select id="to_unit_id" name="to_unit_id" class="field" required>
                                <option value="">Choose a unit…</option>
                                @foreach ($unitGroups as $group)
                                    <optgroup label="{{ $group->name }}">
                                        @foreach ($group->units as $unit)
                                            <option value="{{ $unit->id }}" @selected((string) old('to_unit_id') === (string) $unit->id)>
                                                {{ $unit->code }} — {{ $unit->name }}
                                            </option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="input-label" for="factor">Factor</label>
                            <input id="factor" name="factor" type="number" step="any" min="0" required
                                   value="{{ old('factor') }}" class="field" placeholder="1000">
                            <p class="mt-1 text-xs text-surface-soft">Target = source × factor.</p>
                        </div>

                        <div class="flex items-end">
                            <button type="submit" class="btn-primary w-full sm:w-auto">Define relationship</button>
                        </div>
                    </div>
                </form>
            @endcan

            <div class="mt-5 overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>From</th>
                        <th>To</th>
                        <th class="text-right">Factor</th>
                        <th>Dimension</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($conversions as $conversion)
                        <tr>
                            <td class="font-mono text-xs font-semibold">{{ $conversion->fromUnit?->code }}</td>
                            <td class="font-mono text-xs font-semibold">{{ $conversion->toUnit?->code }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format((float) $conversion->factor, 8, '.', ''), '0'), '.') }}</td>
                            <td class="text-surface-soft">{{ $conversion->fromUnit?->category?->name }}</td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    @can('units.delete')
                                        <form method="post" action="{{ route('units.conversions.destroy', $conversion) }}"
                                              data-confirm="Remove the relationship {{ $conversion->fromUnit?->code }} ↔ {{ $conversion->toUnit?->code }}?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Remove relationship"
                                                    aria-label="Remove relationship {{ $conversion->fromUnit?->code }} to {{ $conversion->toUnit?->code }}"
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
                            <td colspan="5" class="py-6 text-center text-sm text-surface-soft">
                                No relationships defined yet — a unit with no relationship cannot be converted.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
</x-app-layout>
