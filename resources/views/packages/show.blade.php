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
<x-app-layout :title="'Package '.$package->package_code">
    <x-page-header
        :title="'Package '.$package->package_code"
        :subtitle="$package->product?->name.($package->variant ? ' · '.$package->variant->sku : '')"
    >
        <x-slot name="actions">
            <a href="{{ route('packages.trace', $package) }}" class="btn-secondary">Trace yarn → buyer</a>
            <a href="{{ route('packages.slip', $package) }}" target="_blank" class="btn-secondary">Print slip</a>
            <a href="{{ route('packages.index') }}" class="btn-secondary">Back to packages</a>
        </x-slot>
    </x-page-header>

    @php
        $pkgNext = match ($package->status) {
            'open' => 'Open and usable — issue quantities, split, merge or transfer it. Closing the package stops any further issues but keeps its full history.',
            'closed' => 'Closed — no more issues are possible. The quantity history stays on the package journal and the aggregate balance.',
            default => 'Rejected — this package cannot be issued. The rejection reason is on its journal; adjust the stock if the material was moved or damaged.',
        };
    @endphp
    <x-status-stepper
        :steps="['open' => 'Open', 'closed' => 'Closed']"
        :current="$package->status"
    />
    <x-next-action
        :message="$pkgNext"
        :action-label="'Print slip'"
        :action-url="route('packages.slip', $package)"
        :tone="$package->status === 'open' ? 'info' : ($package->status === 'closed' ? 'success' : 'warning')"
    />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-kpi label="Original quantity" :value="rtrim(rtrim(number_format((float) $package->original_quantity, 6, '.', ''), '0'), '.').' '.($package->stockUnit?->symbol ?? '')"
               :hint="$package->quantity_type === 'standard' ? 'Standard (declared)' : 'Actual (variable)'" />
        <x-kpi label="Available quantity" :value="rtrim(rtrim(number_format((float) $package->available_quantity, 6, '.', ''), '0'), '.').' '.($package->stockUnit?->symbol ?? '')"
               accent="inventory"
               :hint="$package->status === 'open' ? 'Open' : ucfirst($package->status)" />
        <x-kpi label="Product aggregate" :value="rtrim(rtrim(number_format((float) $aggregate, 6, '.', ''), '0'), '.').' '.($package->stockUnit?->symbol ?? '')"
               hint="Σ of every open package of this product" />
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        {{-- ------------------------------------------------- detail --}}
        <x-card title="Details" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Status</dt>
                    <dd>
                        @if ($package->status === 'open')
                            <span class="pill pill-success">Open</span>
                        @elseif ($package->status === 'rejected')
                            <span class="pill pill-danger">Rejected</span>
                        @else
                            <span class="pill pill-neutral">Closed</span>
                        @endif
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Package type</dt>
                    <dd class="font-semibold">
                        {{ $package->packageType?->code }} {{ $package->packageType?->symbol }}
                        @if (in_array($package->packageType?->code, ['ROLL', 'OFFCUT'], true))
                            <x-help-tip term="{{ $package->packageType->code === 'ROLL' ? 'Roll' : 'Offcut' }}" />
                        @endif
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Stock unit</dt>
                    <dd class="font-semibold">{{ $package->stockUnit?->code }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Godown / location</dt>
                    <dd class="font-mono text-xs">{{ ($package->godown_id ?? '—') }} / {{ ($package->location_id ?? '—') }}</dd>
                </div>
                @if ($package->parent)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-surface-soft">Origin</dt>
                        <dd>
                            <span class="pill pill-info">{{ $package->lineage ?: 'split' }}</span>
                            <a class="underline" href="{{ route('packages.show', $package->parent) }}">{{ $package->parent->package_code }}</a>
                        </dd>
                    </div>
                @endif
                @if ($package->note)
                    <div class="border-t border-surface-line pt-3 text-surface-soft">{{ $package->note }}</div>
                @endif
            </dl>

            @if ($package->children->isNotEmpty())
                <div class="mt-4 border-t border-surface-line pt-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-surface-soft">Born from this package</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($package->children as $child)
                            <li>
                                <a class="underline" href="{{ route('packages.show', $child) }}">{{ $child->package_code }}</a>
                                <span class="text-surface-soft">
                                    · {{ rtrim(rtrim(number_format((float) $child->available_quantity, 6, '.', ''), '0'), '.') }} {{ $package->stockUnit?->symbol }}
                                    ({{ $child->lineage ?: 'split' }})
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-card>

        {{-- ------------------------------------------------- operations --}}
        @can('units.update')
            <x-card title="Operations" class="lg:col-span-2">
                <div class="grid gap-5 sm:grid-cols-2">
                    <form method="post" action="{{ route('packages.issue', $package) }}">
                        @csrf
                        <p class="text-xs font-bold uppercase tracking-wide text-surface-soft">Partial issue</p>
                        <div class="mt-2 flex items-end gap-2">
                            <div class="grow">
                                <label class="input-label" for="issue-qty">Quantity to issue</label>
                                <input id="issue-qty" name="quantity" type="number" step="any" min="0" required class="field" placeholder="10.25">
                            </div>
                            <div class="grow">
                                <label class="input-label" for="issue-ref">Reference</label>
                                <input id="issue-ref" name="reference" class="field" placeholder="SO-114">
                            </div>
                            <button type="submit" class="btn-secondary shrink-0">Issue</button>
                        </div>
                    </form>

                    <form method="post" action="{{ route('packages.relabel', $package) }}">
                        @csrf
                        <p class="text-xs font-bold uppercase tracking-wide text-surface-soft">Relabel</p>
                        <div class="mt-2 flex items-end gap-2">
                            <div class="grow">
                                <label class="input-label" for="relabel-code">New package code</label>
                                <input id="relabel-code" name="package_code" required class="field" value="{{ $package->package_code }}">
                            </div>
                            <button type="submit" class="btn-secondary shrink-0">Rename</button>
                        </div>
                    </form>

                    <form method="post" action="{{ route('packages.split', $package) }}">
                        @csrf
                        <p class="text-xs font-bold uppercase tracking-wide text-surface-soft">Split into parts</p>
                        <label class="mt-2 input-label" for="split-qtys">Quantities (comma or space separated)</label>
                        <div class="flex items-end gap-2">
                            <input id="split-qtys" name="quantities" required class="field" placeholder="20, 25.5"
                                   value="{{ old('quantities') }}">
                            <button type="submit" class="btn-secondary shrink-0">Split</button>
                        </div>
                        <p class="mt-1 text-xs text-surface-soft">Children inherit product, unit and lineage.</p>
                    </form>

                    @if ($siblings !== [])
                        <form method="post" action="{{ route('packages.merge', $package) }}">
                            @csrf
                            <p class="text-xs font-bold uppercase tracking-wide text-surface-soft">Merge this package into</p>
                            <div class="mt-2 flex items-end gap-2">
                                <div class="grow">
                                    <label class="input-label" for="merge-target">Target package</label>
                                    <select id="merge-target" name="target_id" class="field" required>
                                        @foreach ($siblings as $sibling)
                                            <option value="{{ $sibling['id'] }}">{{ $sibling['code'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn-secondary shrink-0">Merge</button>
                            </div>
                        </form>
                    @endif

                    <form method="post" action="{{ route('packages.transfer', $package) }}" class="sm:col-span-2">
                        @csrf
                        <p class="text-xs font-bold uppercase tracking-wide text-surface-soft">Transfer to another address</p>
                        <div class="mt-2 flex flex-wrap items-end gap-2">
                            <div class="grow">
                                <label class="input-label" for="transfer-godown">Godown</label>
                                <select id="transfer-godown" name="godown_id" class="field" required>
                                    <option value="">Choose a godown…</option>
                                    @foreach ($godowns as $godown)
                                        <option value="{{ $godown->id }}"
                                                @selected((string) old('godown_id') === (string) $godown->id)>
                                            {{ $godown->code }} — {{ $godown->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grow">
                                <label class="input-label" for="transfer-location">Location</label>
                                <select id="transfer-location" name="location_id" class="field">
                                    <option value="">Godown level (no bin)</option>
                                    @foreach ($godowns as $godown)
                                        @foreach ($godown->locations as $location)
                                            <option value="{{ $location->id }}" data-godown="{{ $godown->id }}"
                                                    @selected((string) old('location_id') === (string) $location->id)>
                                                {{ $godown->code }} · {{ $location->code }} — {{ $location->name }}
                                            </option>
                                        @endforeach
                                    @endforeach
                                </select>
                            </div>
                            <div class="grow">
                                <label class="input-label" for="transfer-note">Note</label>
                                <input id="transfer-note" name="note" class="field" placeholder="Moved to dyeing store">
                            </div>
                            <button type="submit" class="btn-secondary shrink-0"
                                    @if ($package->status !== 'open') disabled @endif>Move</button>
                        </div>
                        <p class="mt-1 text-xs text-surface-soft">
                            Posts the ledger AND the package journal in one transaction.
                            @if ($package->godown_id === null)
                                This package has no address yet — the move posts its stock as a first receipt.
                            @endif
                        </p>
                    </form>

                    <div class="sm:col-span-2 border-t border-surface-line pt-4">
                        <div class="flex flex-wrap items-center gap-3">
                            <form method="post" action="{{ route('packages.close', $package) }}"
                                  data-confirm="Close package {{ $package->package_code }}? No further issues will be allowed.">
                                @csrf
                                <button type="submit" class="btn-secondary">Close package</button>
                            </form>

                            <form method="post" action="{{ route('packages.reject', $package) }}" class="flex items-end gap-2">
                                @csrf
                                <div>
                                    <label class="input-label" for="reject-reason">Rejection reason</label>
                                    <input id="reject-reason" name="reason" required class="field" placeholder="Water damage in transit">
                                </div>
                                <button type="submit" class="btn-primary">Reject</button>
                            </form>
                        </div>
                    </div>
                </div>
            </x-card>
        @endcan
    </div>

    {{-- ------------------------------------------------ movement journal --}}
    <div class="mt-4">
        <x-card title="Movement journal" :pad="false">
            <p class="border-b border-surface-line px-4 py-3 text-sm text-surface-soft">
                New rows only: every operation records the availability before and after, and the journal reconciles with the
                available quantity (Σ after − before = {{ rtrim(rtrim(number_format((float) $package->available_quantity, 6, '.', ''), '0'), '.') }}).
            </p>

            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>When</th>
                        <th>Operation</th>
                        <th class="text-right">Quantity</th>
                        <th class="text-right">Available before</th>
                        <th class="text-right">Available after</th>
                        <th>Reference</th>
                        <th>Note</th>
                        <th>By</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($package->movements as $movement)
                        <tr>
                            <td class="whitespace-nowrap text-xs text-surface-soft">{{ $movement->created_at?->format('d M Y H:i') }}</td>
                            <td><span class="pill pill-info">{{ str_replace('_', ' ', $movement->movement_type) }}</span></td>
                            <td class="num">{{ rtrim(rtrim(number_format((float) $movement->quantity, 6, '.', ''), '0'), '.') }}</td>
                            <td class="num text-surface-soft">{{ rtrim(rtrim(number_format((float) $movement->available_before, 6, '.', ''), '0'), '.') }}</td>
                            <td class="num font-semibold">{{ rtrim(rtrim(number_format((float) $movement->available_after, 6, '.', ''), '0'), '.') }}</td>
                            <td class="text-surface-soft">{{ $movement->reference ?: '—' }}</td>
                            <td class="text-surface-soft">
                                {{ $movement->note ?: '—' }}
                                @if ($movement->relatedPackage)
                                    · <a class="underline" href="{{ route('packages.show', $movement->relatedPackage) }}">{{ $movement->relatedPackage->package_code }}</a>
                                @endif
                            </td>
                            <td class="text-surface-soft">{{ $movement->user?->name ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-sm text-surface-soft">No movements yet.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
</x-app-layout>
