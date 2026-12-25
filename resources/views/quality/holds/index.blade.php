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
    $fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
@endphp

<x-app-layout title="Quality holds">
    <x-page-header
        title="Holds & disposition"
        subtitle="Every receipt line still holding undecided quantity. Spend it with a release, a rework or a reject — the equation below must balance."
    >
        <x-slot name="actions">
            @can('quality.create')
                <a href="{{ route('quality.inspections.create') }}" class="btn-secondary">
                    <x-icon name="plus" :size="16" /> New inspection
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        A <x-help-tip term="QA hold" /> keeps received quantity undecided until an inspection releases, reworks or rejects it — the totals on every card below must balance.
    </p>

    <x-list-search :term="$term" placeholder="Search product, code or GRN…" label="Search quality holds" />

    @if ($holds->isEmpty() && $term !== '')
        <x-card :pad="false">
            <x-empty
                title="No holds match '{{ $term }}'"
                description="Check the spelling, or clear the search to see every line still on hold."
                icon="search"
            />
        </x-card>
    @elseif ($holds->isEmpty())
        <x-card :pad="false">
            <x-empty
                title="No holds waiting"
                description="When a receipt line is put on quality hold, it appears here with the inspections that can decide its fate."
                icon="shield"
            />
        </x-card>
    @else
        <div class="space-y-6">
            @foreach ($holds as $hold)
                @php($line = $hold['line'])
                @php($totals = $hold['totals'])
                @php($options = $inspections->get($line->id, collect()))
                @php($history = $dispositions->where('goods_receipt_item_id', $line->id))

                <x-card :pad="false">
                    <header class="flex flex-wrap items-start justify-between gap-3 border-b border-surface-line px-5 py-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($line->goodsReceipt)
                                    <a href="{{ route('purchase.grns.show', $line->goodsReceipt) }}"
                                       class="font-mono text-sm font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                        {{ $line->goodsReceipt->grn_number }}
                                    </a>
                                    <span class="text-xs text-surface-soft">line {{ $line->line_no }}</span>
                                @endif
                                <span class="font-semibold text-surface-ink">{{ $line->product?->name ?? 'Product #'.$line->product_id }}</span>
                                @if ($line->hold_reason)
                                    <span class="pill pill-warning">{{ $line->hold_reason }}</span>
                                @endif
                            </div>

                            <p class="mt-2 font-mono text-xs leading-relaxed text-surface-ink">
                                held ({{ $fmt($totals['held']) }})
                                = released ({{ $fmt($totals['released']) }})
                                + reworked ({{ $fmt($totals['reworked']) }})
                                + rejected ({{ $fmt($totals['rejected']) }})
                                + remaining ({{ $fmt($totals['remaining']) }})
                                {{ $line->unit?->code }}
                            </p>
                        </div>

                        <div class="text-right">
                            <span class="pill pill-warning">Remaining {{ $fmt($totals['remaining']) }}</span>
                        </div>
                    </header>

                    @if ($history->isNotEmpty())
                        <div class="border-b border-surface-line px-5 py-3">
                            <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-surface-soft">Already decided</p>
                            <ul class="flex flex-wrap gap-2">
                                @foreach ($history as $disposition)
                                    <li class="rounded-md border border-surface-line bg-surface-muted/50 px-2.5 py-1 text-xs">
                                        <span @class([
                                            'pill',
                                            'pill-success' => $disposition->disposition === 'release',
                                            'pill-warning' => $disposition->disposition === 'rework',
                                            'pill-danger' => $disposition->disposition === 'reject',
                                        ])>
                                            {{ ucfirst($disposition->disposition) }}
                                        </span>
                                        <span class="ml-1 font-mono">{{ $fmt($disposition->quantity) }}</span>
                                        <span class="text-surface-soft">· {{ $disposition->reason }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($options->isEmpty())
                        <div class="px-5 py-4 text-sm text-surface-soft">
                            No completed inspection is linked to this lot yet —
                            @if (crudEnabled())
                                <a href="{{ route('quality.inspections.create', ['goods_receipt_item_id' => $line->id]) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                                    open one for line {{ $line->line_no }}
                                </a>.
                            @else
                                an inspection must be opened first (display-only mode: Create is switched off).
                            @endif
                            A disposition is refused without the inspection that decided the hold.
                        </div>
                    @else
                        @can('quality.approve')
                            <form method="post" action="{{ route('quality.holds.dispose', $line) }}"
                                  class="px-5 py-4"
                                  x-data="{
                                      godowns: @js($godowns->map(fn ($godown) => ['id' => $godown->id, 'code' => $godown->code, 'name' => $godown->name, 'locations' => $godown->locations->map(fn ($location) => ['id' => $location->id, 'code' => $location->code, 'name' => $location->name])->values()])->values()),
                                      type: @js((string) old('disposition', 'release')),
                                      godownId: @js((string) old('godown_id', '')),
                                      locationId: @js((string) old('location_id', '')),
                                      get isRelease() { return this.type === 'release'; },
                                      locations() {
                                          const godown = this.godowns.find(g => String(g.id) === String(this.godownId));
                                          return godown ? godown.locations : [];
                                      },
                                      onGodownChange() { this.locationId = ''; }
                                  }">
                                @csrf

                                <div class="grid gap-4 sm:grid-cols-12">
                                    <div class="sm:col-span-4">
                                        <label for="inspection_id_{{ $line->id }}" class="field-label">
                                            <span class="text-rose-500">*</span> Inspection
                                        </label>
                                        <select id="inspection_id_{{ $line->id }}" name="inspection_id" class="field" required>
                                            @foreach ($options as $inspection)
                                                <option value="{{ $inspection->id }}" @selected((string) old('inspection_id') === (string) $inspection->id)>
                                                    {{ $inspection->inspection_number }} ({{ ucfirst($inspection->result) }})
                                                </option>
                                            @endforeach
                                        </select>
                                        <x-input-error :messages="$errors->get('inspection_id')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-3">
                                        <label for="disposition_{{ $line->id }}" class="field-label">
                                            <span class="text-rose-500">*</span> Disposition
                                        </label>
                                        <select id="disposition_{{ $line->id }}" name="disposition" class="field"
                                                x-model="type" required>
                                            @foreach ($dispositionOptions as $key => $label)
                                                <option value="{{ $key }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <x-input-error :messages="$errors->get('disposition')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label for="quantity_{{ $line->id }}" class="field-label">
                                            <span class="text-rose-500">*</span> Quantity
                                        </label>
                                        <input id="quantity_{{ $line->id }}" type="number" step="any" min="0"
                                               class="field" name="quantity" required
                                               value="{{ old('quantity', $totals['remaining']) }}"
                                               max="{{ $totals['remaining'] }}">
                                        <x-input-error :messages="$errors->get('quantity')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-3" x-show="isRelease" x-cloak>
                                        <label for="godown_id_{{ $line->id }}" class="field-label">
                                            <span class="text-rose-500">*</span> Release into godown
                                        </label>
                                        <select id="godown_id_{{ $line->id }}" name="godown_id" class="field"
                                                x-model="godownId" @change="onGodownChange()">
                                            <option value="">— choose a godown —</option>
                                            @foreach ($godowns as $godown)
                                                <option value="{{ $godown->id }}">{{ $godown->code }} — {{ $godown->name }}</option>
                                            @endforeach
                                        </select>
                                        <x-input-error :messages="$errors->get('godown_id')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-3" x-show="isRelease" x-cloak>
                                        <label for="location_id_{{ $line->id }}" class="field-label">
                                            Location
                                        </label>
                                        <select id="location_id_{{ $line->id }}" name="location_id" class="field"
                                                x-model="locationId">
                                            <option value="">— any location in that godown —</option>
                                            <template x-for="location in locations()" :key="location.id">
                                                <option :value="location.id" x-text="location.code + ' — ' + location.name"></option>
                                            </template>
                                        </select>
                                        <p class="mt-1 text-xs text-surface-soft">Only bins of the chosen godown are offered.</p>
                                        <x-input-error :messages="$errors->get('location_id')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-6">
                                        <label for="reason_{{ $line->id }}" class="field-label">
                                            <span class="text-rose-500">*</span> Reason
                                        </label>
                                        <input id="reason_{{ $line->id }}" type="text" class="field" name="reason"
                                               value="{{ old('reason') }}" required
                                               placeholder="Re-inspection passed / scrap / rework note">
                                        <x-input-error :messages="$errors->get('reason')" class="mt-1" />
                                    </div>

                                    <div class="sm:col-span-6">
                                        <label for="notes_{{ $line->id }}" class="field-label">Notes</label>
                                        <input id="notes_{{ $line->id }}" type="text" class="field" name="notes"
                                               value="{{ old('notes') }}" placeholder="optional">
                                    </div>
                                </div>

                                <div class="mt-4 flex flex-wrap items-center gap-3">
                                    <button type="submit" class="btn-primary">Record disposition</button>
                                    <p class="text-xs text-surface-soft">
                                        Only <span class="font-semibold">release</span> posts stock, through the single stock
                                        writer; rework and reject post nothing, so a rework loop can never double-count.
                                    </p>
                                </div>
                            </form>
                        @else
                            <p class="px-5 py-4 text-xs text-surface-soft">
                                Disposing a hold needs the <span class="font-mono">quality.approve</span> permission.
                            </p>
                        @endcan
                    @endif
                </x-card>
            @endforeach
        </div>
    @endif
</x-app-layout>
