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
    $isDraft = $inspection->status === 'draft';

    $resultPill = [
        'pending' => 'pill-neutral',
        'pass' => 'pill-success',
        'fail' => 'pill-danger',
        'hold' => 'pill-warning',
    ][$inspection->result ?? 'pending'] ?? 'pill-neutral';
@endphp

<x-app-layout :title="$inspection->inspection_number">
    <x-page-header
        :title="$inspection->inspection_number"
        :subtitle="$inspection->defect_summary ?? ($inspection->standard?->name ?? 'Quality inspection record')"
    >
        <x-slot name="actions">
            @can('quality.create')
                <a href="{{ route('quality.inspections.create') }}" class="btn-secondary">
                    <x-icon name="plus" :size="16" /> New inspection
                </a>
            @endcan
            @if ($line && (float) $line->held_quantity > 0)
                @can('quality.view')
                    <a href="{{ route('quality.holds.index') }}" class="btn-primary">
                        <x-icon name="arrow-right" :size="16" /> Hold workbench
                    </a>
                @endcan
            @endif
        </x-slot>
    </x-page-header>

    @include('quality._tabs')

    @php
        $insNext = $isDraft
            ? 'Enter readings for all mandatory criteria, attach lab reports if needed, and sign off as Pass, Fail, or Hold.'
            : ($line && (float) $line->held_quantity > 0
                ? 'Inspection signed off. Use the Hold Workbench to release, rework, or reject any remaining held quantity.'
                : 'Inspection signed off and closed.');
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft Readings', 'completed' => 'Signed Off']"
        :current="$inspection->status"
    />
    <x-next-action
        :message="$insNext"
        :action-label="(! $isDraft && $line && (float) $line->held_quantity > 0) ? 'Open Hold Workbench' : null"
        :action-url="(! $isDraft && $line && (float) $line->held_quantity > 0) ? route('quality.holds.index') : null"
        :tone="$isDraft ? 'info' : 'success'"
    />

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        Any quantity this inspection holds becomes a <x-help-tip term="QA hold" /> — it leaves stock undecided until the Hold Workbench releases, reworks or rejects it.
    </p>

    {{-- The direct lot link, in both directions. --}}
    <div class="mb-6 flex flex-wrap items-center gap-2 text-sm text-surface-soft">
        <span class="pill @class(['pill-success' => $inspection->status === 'completed', 'pill-neutral' => $isDraft])">
            {{ ucfirst($inspection->status) }}
        </span>
        <span class="pill {{ $resultPill }}">{{ ucfirst($inspection->result ?? 'pending') }}</span>

        @if ($inspection->standard)
            <span>· standard</span>
            <a href="{{ route('quality.standards.show', $inspection->standard) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                {{ $inspection->standard->code }}
            </a>
        @endif

        @if ($inspection->goodsReceipt)
            <span>· receipt</span>
            <a href="{{ route('purchase.grns.show', $inspection->goodsReceipt) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                {{ $inspection->goodsReceipt->grn_number }}
            </a>
            @if ($inspection->goodsReceiptItem)
                <span>line {{ $inspection->goodsReceiptItem->line_no }}</span>
            @endif
        @elseif ($inspection->lot_reference)
            <span>· batch {{ $inspection->lot_reference }}</span>
        @endif

        @if ($inspection->product)
            <span>· item</span>
            <span class="text-surface-ink">{{ $inspection->product->name }}</span>
        @endif

        @if ($inspection->inventoryPackage)
            <span>· package</span>
            <span class="font-mono text-xs text-surface-ink">{{ $inspection->inventoryPackage->package_code }}</span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-card title="Measured readings" :pad="false">
                @if ($readingRows->isEmpty() && $results->isEmpty())
                    <x-empty
                        title="No criteria to read"
                        description="This inspection has no standard attached, so nothing is being measured yet."
                        icon="ruler"
                    />
                @elseif (crudEnabled())
                    <form method="post" action="{{ route('quality.inspections.results.store', $inspection) }}">
                        @csrf

                        <div class="overflow-x-auto">
                            <table class="erp-table">
                                <thead>
                                <tr>
                                    <th>Criterion</th>
                                    <th>Band</th>
                                    <th>Reading</th>
                                    <th>Note</th>
                                    <th>Verdict</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($readingRows->isEmpty() ? $results->map(fn ($result) => ['criterion' => null, 'result' => $result]) : $readingRows as $index => $row)
                                    @php($criterion = $row['criterion'])
                                    @php($result = $row['result'])
                                    @php($type = $criterion?->data_type ?? $result?->data_type)
                                    @php($numeric = in_array($type, ['decimal', 'integer', 'measurement'], true))
                                    <tr>
                                        <td class="font-semibold">
                                            {{ $criterion?->name ?? $result?->criterion_name }}
                                            @if ($criterion?->is_mandatory)
                                                <span class="ml-1 text-rose-500" title="Mandatory">*</span>
                                            @endif
                                            <input type="hidden" name="results[{{ $index }}][quality_criterion_id]" value="{{ $criterion?->id ?? $result?->quality_criterion_id }}">
                                        </td>
                                        <td class="font-mono text-xs text-surface-soft">
                                            @if ($numeric)
                                                {{ $criterion?->min_value ?? $result?->min_value ?? '−∞' }}
                                                …
                                                {{ $criterion?->max_value ?? $result?->max_value ?? '+∞' }}
                                                {{ $criterion?->unit?->code ?? $result?->unit?->code ?? '' }}
                                            @else
                                                <span>—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($isDraft)
                                                @if ($numeric)
                                                    <input type="number" step="any" class="field max-w-[10rem] py-1.5"
                                                           name="results[{{ $index }}][measured_value]"
                                                           value="{{ old("results.{$index}.measured_value", $result?->measured_value) }}"
                                                           aria-label="Measured value">
                                                @else
                                                    <input type="text" class="field max-w-[14rem] py-1.5"
                                                           name="results[{{ $index }}][measured_text]"
                                                           value="{{ old("results.{$index}.measured_text", $result?->measured_text) }}"
                                                           placeholder="{{ $type === 'boolean' ? 'yes / no' : 'reading' }}"
                                                           aria-label="Measured reading">
                                                @endif
                                            @else
                                                <span class="font-mono text-sm">
                                                    {{ $numeric ? $fmt($result?->measured_value ?? 0) : ($result?->measured_text ?? '—') }}
                                                    {{ $numeric ? ($criterion?->unit?->code ?? $result?->unit?->code ?? '') : '' }}
                                                </span>
                                            @endif
                                            <x-input-error :messages="$errors->get('results.' . $index . '.measured_value')" class="mt-1" />
                                            <x-input-error :messages="$errors->get('results.' . $index . '.measured_text')" class="mt-1" />
                                        </td>
                                        <td>
                                            @if ($isDraft)
                                                <input type="text" class="field max-w-[12rem] py-1.5"
                                                       name="results[{{ $index }}][note]"
                                                       value="{{ old("results.{$index}.note", $result?->note) }}"
                                                       placeholder="optional" aria-label="Reading note">
                                            @else
                                                <span class="text-xs text-surface-soft">{{ $result?->note ?? '—' }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($result !== null)
                                                <span @class(['pill', 'pill-success' => $result->is_pass, 'pill-danger' => ! $result->is_pass])>
                                                    {{ $result->is_pass ? 'Pass' : 'Fail' }}
                                                </span>
                                            @else
                                                <span class="pill pill-neutral">Not read</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($isDraft)
                            <div class="flex items-center gap-3 border-t border-surface-line px-5 py-4">
                                <button type="submit" class="btn-secondary">Save readings</button>
                                <p class="text-xs text-surface-soft">
                                    Saving snapshots each criterion (name, unit, band) onto its row — later edits to the
                                    standard cannot rewrite it.
                                </p>
                            </div>
                        @endif
                    </form>
                @else
                    {{-- Phase 23 — display-only mode: readings stay visible, never re-entered. --}}
                    <p class="px-4 py-3 text-sm text-surface-soft">
                        Display-only mode — readings cannot be entered while Create/Edit/Delete are switched off.
                    </p>
                @endif
            </x-card>

            @if ($isDraft && crudEnabled())
                <x-card title="Sign off" class="mt-6">
                    <p class="mb-4 text-sm text-surface-soft">
                        The quantities must balance: <span class="font-mono">accepted + rejected + held = {{ $fmt($inspection->inspected_quantity) }}</span>
                        inspected. A hold leaves quantity waiting on the disposition workbench.
                    </p>

                    <form method="post" action="{{ route('quality.inspections.complete', $inspection) }}">
                        @csrf

                        <div class="grid gap-4 sm:grid-cols-4">
                            <div>
                                <label for="result" class="field-label"><span class="text-rose-500">*</span> Verdict</label>
                                <select id="result" name="result" class="field" required>
                                    <option value="pass" @selected(old('result') === 'pass')>Pass</option>
                                    <option value="fail" @selected(old('result') === 'fail')>Fail</option>
                                    <option value="hold" @selected(old('result') === 'hold')>Hold</option>
                                </select>
                                <x-input-error :messages="$errors->get('result')" class="mt-1" />
                            </div>

                            <x-text-field label="Accepted" name="accepted_quantity" type="number"
                                          :value="old('accepted_quantity', 0)" required />
                            <x-text-field label="Rejected" name="rejected_quantity" type="number"
                                          :value="old('rejected_quantity', 0)" required />
                            <x-text-field label="Held" name="held_quantity" type="number"
                                          :value="old('held_quantity', 0)" required />
                        </div>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <x-text-field label="Defect summary" name="defect_summary"
                                          :value="old('defect_summary', $inspection->defect_summary)"
                                          placeholder="What went wrong, in one line" />
                            <x-text-field label="Notes" name="notes" :value="old('notes', $inspection->notes)" />
                        </div>

                        @can('quality.approve')
                            <div class="mt-4 flex items-center gap-3">
                                <button type="submit" class="btn-primary">Complete inspection</button>
                            </div>
                        @else
                            <p class="mt-4 text-xs text-surface-soft">
                                Signing off needs the <span class="font-mono">quality.approve</span> permission.
                            </p>
                        @endcan
                    </form>
                </x-card>
            @endif

            <x-attach-drop
                attachable-type="inspection"
                :attachable-id="$inspection->id"
                :attachments="$inspection->attachments"
                :store-route="route('quality.attachments.store')"
                download-route="quality.attachments.download"
                destroy-route="quality.attachments.destroy"
                :can-upload="auth()->user()?->can('quality.update') ?? false"
                :can-delete="auth()->user()?->can('quality.update') ?? false"
                title="Evidence &amp; test certificates"
            />

            @if ($dispositions->isNotEmpty())
                <x-card title="Dispositions booked against this lot" class="mt-6" :pad="false">
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Type</th>
                                <th>Quantity</th>
                                <th>Address</th>
                                <th>Reason</th>
                                <th>By</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($dispositions as $disposition)
                                <tr>
                                    <td>
                                        <span @class([
                                            'pill',
                                            'pill-success' => $disposition->disposition === 'release',
                                            'pill-warning' => $disposition->disposition === 'rework',
                                            'pill-danger' => $disposition->disposition === 'reject',
                                        ])>
                                            {{ ucfirst($disposition->disposition) }}
                                        </span>
                                    </td>
                                    <td class="font-mono text-xs">{{ $fmt($disposition->quantity) }}</td>
                                    <td class="text-xs text-surface-soft">
                                        {{ $disposition->godown?->code ?? '—' }}{{ $disposition->location ? ' / '.$disposition->location->code : '' }}
                                    </td>
                                    <td class="text-xs">{{ $disposition->reason }}</td>
                                    <td class="text-xs text-surface-soft">{{ $disposition->disposer?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @endif
        </div>

        <div>
            <x-card title="Quantities">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Inspected</dt>
                        <dd class="font-mono font-semibold">{{ $fmt($inspection->inspected_quantity) }} {{ $inspection->unit?->code }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Accepted</dt>
                        <dd class="font-mono font-semibold text-emerald-600 dark:text-emerald-400">{{ $fmt($inspection->accepted_quantity) }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Rejected</dt>
                        <dd class="font-mono font-semibold text-rose-600 dark:text-rose-400">{{ $fmt($inspection->rejected_quantity) }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Held</dt>
                        <dd class="font-mono font-semibold text-amber-600 dark:text-amber-400">{{ $fmt($inspection->held_quantity) }}</dd>
                    </div>
                </dl>

                <p class="mt-3 border-t border-surface-line pt-3 font-mono text-xs text-surface-soft">
                    {{ $fmt($inspection->inspected_quantity) }} = {{ $fmt($inspection->accepted_quantity) }}
                    + {{ $fmt($inspection->rejected_quantity) }} + {{ $fmt($inspection->held_quantity) }}
                </p>
            </x-card>

            @if ($totals !== null && $line)
                <x-card title="Hold on receipt line {{ $line->line_no }}" class="mt-6">
                    <p class="font-mono text-xs leading-relaxed text-surface-ink">
                        held ({{ $fmt($totals['held']) }})
                        = released ({{ $fmt($totals['released']) }})
                        + reworked ({{ $fmt($totals['reworked']) }})
                        + rejected ({{ $fmt($totals['rejected']) }})
                        + remaining ({{ $fmt($totals['remaining']) }})
                    </p>

                    <p class="mt-3 text-xs text-surface-soft">
                        Nothing in this hold is in stock yet. Spend it from the workbench, where only a
                        <span class="font-semibold">release</span> posts an inward movement — rework and reject
                        post nothing at all.
                    </p>

                    @can('quality.approve')
                        <a href="{{ route('quality.holds.index') }}" class="btn-secondary mt-4 inline-flex">
                            Open hold workbench <x-icon name="arrow-right" :size="14" />
                        </a>
                    @endcan
                </x-card>
            @endif

            <x-card title="Record" class="mt-6">
                <dl class="space-y-3 text-sm">
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Inspected by</dt>
                        <dd class="text-right font-semibold">{{ $inspection->inspector?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">At</dt>
                        <dd class="text-right text-surface-soft">{{ $inspection->inspected_at?->format('d M Y H:i') ?? '—' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Completed by</dt>
                        <dd class="text-right font-semibold">{{ $inspection->completer?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">At</dt>
                        <dd class="text-right text-surface-soft">{{ $inspection->completed_at?->format('d M Y H:i') ?? '—' }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3">
                        <dt class="text-surface-soft">Stage</dt>
                        <dd class="text-right font-semibold">
                            {{ ['receipt' => 'Incoming / receipt', 'in_process' => 'In process', 'final' => 'Final'][$inspection->inspection_stage] ?? $inspection->inspection_stage }}
                        </dd>
                    </div>
                </dl>
            </x-card>
        </div>
    </div>
</x-app-layout>
