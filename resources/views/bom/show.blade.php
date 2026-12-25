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

    $statusPill = [
        'draft' => 'pill-warning',
        'approved' => 'pill-success',
        'retired' => 'pill-neutral',
    ][$version->status] ?? 'pill-neutral';

    $isDraft = $version->status === 'draft';
    $isApproved = $version->status === 'approved';
@endphp

<x-app-layout :title="$bom->code">
    <x-page-header
        :title="$bom->code.' — '.$bom->name"
        :subtitle="$bom->description ?? ('Bill of materials for '.($bom->product?->name ?? 'a product'))"
    >
        <x-slot name="actions">
            @can('bom.update')
                @if ($isDraft)
                    <a href="{{ route('bom.versions.edit', [$bom, $version]) }}" class="btn-secondary">
                        <x-icon name="pencil" :size="16" /> Edit draft
                    </a>
                @endif
                <form method="post" action="{{ route('bom.versions.store', $bom) }}">
                    @csrf
                    <button type="submit" class="btn-secondary">
                        <x-icon name="plus" :size="16" /> New draft version
                    </button>
                </form>
            @endcan
        </x-slot>
    </x-page-header>

    @include('formulas._tabs')

    @php
        $bomNext = match ($version->status) {
            'draft' => 'This version is still a draft. Edit it and run your test cases, then send it for approval — an approved version stays locked, so any change starts from a new draft.',
            'approved' => 'Approved and in use for costing. To change the calculation, start a new draft version — this one stays on record as history.',
            default => 'Retired. New work no longer uses it — start a new draft if you need it again.',
        };
        $canEditBom = $isDraft && auth()->user()?->can('bom.update');
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'approved' => 'Approved', 'retired' => 'Retired']"
        :current="$version->status"
    />
    <x-next-action
        :message="$bomNext"
        :action-label="$canEditBom ? 'Edit draft' : null"
        :action-url="$canEditBom ? route('bom.versions.edit', [$bom, $version]) : null"
        :tone="$version->status === 'approved' ? 'success' : ($version->status === 'retired' ? 'warning' : 'info')"
    />

    <div class="mb-6 flex flex-wrap items-center gap-2 text-sm text-surface-soft">
        <span class="pill {{ $statusPill }}">{{ ucfirst($version->status) }} v{{ $version->version_no }}</span>
        <span>·</span>
        <span>product <span class="text-surface-ink">{{ $bom->product?->name }}</span></span>
        @if ($bom->variant)
            <span>· variant <span class="text-surface-ink">{{ $bom->variant->sku }}</span></span>
        @else
            <span>· <span class="text-surface-ink">product level</span></span>
        @endif
        @if ($version->effective_from)
            <span>·</span>
            <span>
                effective {{ $version->effective_from->toDateString() }}
                @if ($version->effective_to)
                    → {{ $version->effective_to->toDateString() }}
                @endif
            </span>
        @endif
        @unless ($bom->is_active)
            <span class="pill pill-neutral">BOM inactive</span>
        @endunless
    </div>

    @if ($versions->count() > 1)
        <div class="mb-6 flex flex-wrap gap-2">
            @foreach ($versions as $candidate)
                <a href="{{ route('bom.show', ['bom' => $bom, 'version' => $candidate->id]) }}"
                   @class([
                       'pill',
                       'pill-success' => $candidate->status === 'approved' && $candidate->id === $version->id,
                       'pill-warning' => $candidate->status === 'draft' && $candidate->id === $version->id,
                       'pill-neutral' => $candidate->id !== $version->id,
                   ])>
                    v{{ $candidate->version_no }} · {{ $candidate->status }}
                </a>
            @endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Component lines" :pad="false">
                @if ($version->items->isEmpty())
                    <x-empty title="No components" description="Add component lines to this draft before approval." icon="box" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Component</th>
                                <th>Mode</th>
                                <th>Required</th>
                                <th>Unit</th>
                                <th>Wastage</th>
                                <th>Mappings</th>
                                <th>Substitutes</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($version->items as $item)
                                <tr>
                                    <td>
                                        <span class="font-semibold">{{ $item->componentProduct?->code }}</span>
                                        <span class="text-xs text-surface-soft">{{ $item->componentProduct?->name }}</span>
                                        @if ($item->componentVariant)
                                            <span class="pill pill-neutral">{{ $item->componentVariant->sku }}</span>
                                        @endif
                                        @if ($item->is_optional)
                                            <span class="pill pill-warning">Optional</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($item->quantity_mode === 'formula')
                                            <span class="pill pill-info">Formula</span>
                                            <div class="text-xs text-surface-soft">{{ $item->formula?->code }}</div>
                                        @else
                                            <span class="pill pill-neutral">Fixed</span>
                                        @endif
                                    </td>
                                    <td class="font-mono text-xs">
                                        {{ $item->quantity_mode === 'fixed' ? $fmt($item->fixed_quantity) : 'formula' }}
                                    </td>
                                    <td class="text-xs">{{ $item->unit?->code }}</td>
                                    <td class="text-xs text-surface-soft">{{ $fmt($item->wastage_pct) }}%</td>
                                    <td class="text-xs">
                                        @forelse ($item->formulaMappings as $mapping)
                                            <div class="font-mono">
                                                {{ $mapping->variable_code }} ←
                                                {{ str_replace('_', ' ', $mapping->source_type) }}
                                                @if ($mapping->constant_value !== null)
                                                    ({{ $mapping->constant_value }})
                                                @endif
                                                @if ($mapping->sourceAttribute)
                                                    [{{ $mapping->sourceAttribute->code }}]
                                                @endif
                                            </div>
                                        @empty
                                            <span class="text-surface-soft">—</span>
                                        @endforelse
                                    </td>
                                    <td class="text-xs">
                                        @forelse ($item->substitutions as $sub)
                                            <div>
                                                {{ $sub->substituteProduct?->code }}
                                                × {{ $fmt($sub->conversion_factor) }}
                                                @unless ($sub->is_active)
                                                    <span class="text-surface-soft">(off)</span>
                                                @endunless
                                            </div>
                                        @empty
                                            <span class="text-surface-soft">—</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            <x-card title="Explode preview" subtitle="Material requirements for a target quantity — nothing is stored by a preview.">
                <form method="post" action="{{ route('bom.explode', $bom) }}" class="mb-5 flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="version_id" value="{{ $version->id }}">

                    <div>
                        <label class="field-label" for="target_quantity">Target quantity</label>
                        <input id="target_quantity" name="target_quantity" type="number" step="any" min="0.000001"
                               value="{{ old('target_quantity', $explosionQuantity ?? $version->base_quantity) }}"
                               class="field w-40">
                    </div>
                    <div>
                        <label class="field-label" for="as_of">As of</label>
                        <input id="as_of" name="as_of" type="date"
                               value="{{ old('as_of', $explosionAsOf ?? now()->toDateString()) }}" class="field w-44">
                    </div>

                    <button type="submit" class="btn-secondary">Explode BOM</button>

                    <p class="text-xs text-surface-soft">
                        {{ $fmt($version->base_quantity) }} {{ $version->yieldUnit?->code }} base → requirements scale proportionally.
                    </p>
                </form>

                @isset($explosion)
                    <div class="mb-4 rounded-xl border border-brand-500/30 bg-brand-500/5 p-4 text-sm">
                        <p class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Requirements for</p>
                        <p class="mt-1 text-lg font-bold text-surface-ink">
                            {{ $fmt($explosion->targetQuantity) }} {{ $explosion->yieldUnitCode }}
                            <span class="text-sm font-normal text-surface-soft">of {{ $explosion->productCode }} as of {{ $explosion->asOf }}</span>
                        </p>
                    </div>

                    <div class="mb-5 overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Component</th>
                                <th>Mode</th>
                                <th>Required</th>
                                <th>Wastage</th>
                                <th>Formula</th>
                                <th>Substitutes</th>
                            </tr>
                            </thead>
                            <tbody>
                            @include('bom._tree', ['nodes' => $explosion->tree, 'depth' => 0])
                            </tbody>
                        </table>
                    </div>

                    <h3 class="mb-2 text-xs font-bold uppercase tracking-wider text-surface-soft">Consolidated leaf materials</h3>
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Product</th>
                                <th>Unit</th>
                                <th>Required</th>
                                <th>Optional</th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse ($explosion->consolidatedLeaves as $leaf)
                                <tr>
                                    <td>
                                        <span class="font-semibold">{{ $leaf['product_code'] }}</span>
                                        <span class="text-xs text-surface-soft">{{ $leaf['product_name'] }}</span>
                                        @if ($leaf['variant_sku'])
                                            <span class="pill pill-neutral">{{ $leaf['variant_sku'] }}</span>
                                        @endif
                                    </td>
                                    <td class="text-xs">{{ $leaf['unit_code'] }}</td>
                                    <td class="font-mono text-xs">{{ $fmt($leaf['required_quantity']) }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-warning' => $leaf['is_optional'], 'pill-neutral' => ! $leaf['is_optional']])>
                                            {{ $leaf['is_optional'] ? 'Optional' : 'Required' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-sm text-surface-soft">Every component has its own BOM — see the tree above.</td>
                                </tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                @endisset
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Version">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Base production</dt>
                        <dd class="mt-1">{{ $fmt($version->base_quantity) }} {{ $version->yieldUnit?->code }} — {{ $version->yieldUnit?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Effective window</dt>
                        <dd class="mt-1">
                            {{ $version->effective_from?->toDateString() ?? 'Not set' }}
                            @if ($version->effective_to)
                                → {{ $version->effective_to->toDateString() }}
                            @endif
                        </dd>
                    </div>
                    @if ($version->change_notes)
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Change notes</dt>
                            <dd class="mt-1 text-surface-soft">{{ $version->change_notes }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-5 border-t border-surface-line pt-4">
                    @if ($isDraft)
                        <p class="mb-3 text-sm text-surface-soft">
                            Approval requires at least one component and a valid effective window with no overlap.
                        </p>

                        @can('bom.approve')
                            <form method="post" action="{{ route('bom.versions.approve', [$bom, $version]) }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label class="field-label" for="approve_from">Effective from</label>
                                    <input id="approve_from" name="effective_from" type="date" class="field"
                                           value="{{ old('effective_from', $version->effective_from?->toDateString() ?? now()->toDateString()) }}">
                                </div>
                                <div>
                                    <label class="field-label" for="approve_to">Effective to (optional)</label>
                                    <input id="approve_to" name="effective_to" type="date" class="field"
                                           value="{{ old('effective_to', $version->effective_to?->toDateString()) }}">
                                </div>
                                <button type="submit" class="btn-primary w-full">Approve v{{ $version->version_no }}</button>
                            </form>
                        @endcan
                    @elseif ($isApproved)
                        @can('bom.approve')
                            <form method="post" action="{{ route('bom.versions.retire', [$bom, $version]) }}"
                                  data-confirm="Retire v{{ $version->version_no }}?">
                                @csrf
                                <button type="submit" class="btn-secondary w-full">Retire v{{ $version->version_no }}</button>
                            </form>
                        @endcan
                    @else
                        <p class="text-sm text-surface-soft">This version is retired.</p>
                    @endif
                </div>
            </x-card>

            <x-attach-drop
                attachable-type="bom_version"
                :attachable-id="$version->id"
                :attachments="$attachments"
                store-route="{{ route('bom.attachments.store') }}"
                download-route="bom.attachments.download"
                destroy-route="bom.attachments.destroy"
                :can-upload="auth()->user()->can('bom.update')"
                :can-delete="auth()->user()->can('bom.update')"
                title="Spec sheets & documents"
            />
        </div>
    </div>
</x-app-layout>
