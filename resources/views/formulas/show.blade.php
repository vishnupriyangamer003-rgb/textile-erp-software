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
    $previewInputs = $previewInputs ?? [];
@endphp

<x-app-layout :title="$formula->code">
    <x-page-header
        :title="$formula->code.' — '.$formula->name"
        :subtitle="$formula->description ?? 'Versioned formula with unit-aware inputs and stored test cases.'"
    >
        <x-slot name="actions">
            @can('formulas.update')
                @if ($isDraft)
                    <a href="{{ route('formulas.versions.edit', [$formula, $version]) }}" class="btn-secondary">
                        <x-icon name="pencil" :size="16" /> Edit draft
                    </a>
                @endif
                <form method="post" action="{{ route('formulas.versions.store', $formula) }}">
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
        $formulaNext = match ($version->status) {
            'draft' => 'This version is still a draft. Edit it and run your stored test cases, then send it for approval — an approved version stays locked, so any change starts from a new draft.',
            'approved' => 'Approved and in use. To change the calculation, start a new draft version — this one stays on record as history.',
            default => 'Retired. New work no longer resolves to it — start a new draft if you need it again.',
        };
        $canEditFormula = $isDraft && auth()->user()?->can('formulas.update');
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'approved' => 'Approved', 'retired' => 'Retired']"
        :current="$version->status"
    />
    <x-next-action
        :message="$formulaNext"
        :action-label="$canEditFormula ? 'Edit draft' : null"
        :action-url="$canEditFormula ? route('formulas.versions.edit', [$formula, $version]) : null"
        :tone="$version->status === 'approved' ? 'success' : ($version->status === 'retired' ? 'warning' : 'info')"
    />

    <div class="mb-6 flex flex-wrap items-center gap-2 text-sm text-surface-soft">
        <span class="pill {{ $statusPill }}">{{ ucfirst($version->status) }} v{{ $version->version_no }}</span>
        <span>·</span>
        <span>type <span class="text-surface-ink">{{ $formula->type?->name ?? '—' }}</span></span>
        <span>·</span>
        <span>product <span class="text-surface-ink">{{ $formula->product?->name ?? 'all products' }}</span></span>
        @if ($version->effective_from)
            <span>·</span>
            <span>
                effective {{ $version->effective_from->toDateString() }}
                @if ($version->effective_to)
                    → {{ $version->effective_to->toDateString() }}
                @endif
            </span>
        @endif
        @unless ($formula->is_active)
            <span class="pill pill-neutral">Formula inactive</span>
        @endunless
    </div>

    @if ($versions->count() > 1)
        <div class="mb-6 flex flex-wrap gap-2">
            @foreach ($versions as $candidate)
                <a href="{{ route('formulas.show', ['formula' => $formula, 'version' => $candidate->id]) }}"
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
            <x-card title="Calculation">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Expression</dt>
                        <dd class="mt-1 rounded-lg bg-surface-muted/50 px-3 py-2 font-mono text-sm">{{ $version->expression }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Output unit</dt>
                        <dd class="mt-1">{{ $version->outputUnit?->code }} — {{ $version->outputUnit?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Wastage</dt>
                        <dd class="mt-1">{{ $fmt($version->wastage_pct) }}%</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Rounding</dt>
                        <dd class="mt-1">{{ ucwords(str_replace('_', ' ', $version->rounding_mode)) }} · {{ $version->precision }} dp</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Clamp</dt>
                        <dd class="mt-1">{{ $version->min_result !== null ? $fmt($version->min_result) : '−∞' }} … {{ $version->max_result !== null ? $fmt($version->max_result) : '+∞' }}</dd>
                    </div>
                    @if ($version->change_notes)
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Change notes</dt>
                            <dd class="mt-1 text-surface-soft">{{ $version->change_notes }}</dd>
                        </div>
                    @endif
                </dl>
            </x-card>

            <x-card title="Variables" :pad="false">
                @if ($version->variables->isEmpty())
                    <x-empty title="No variables" description="This formula uses constants only." icon="function" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Code</th>
                                <th>Label</th>
                                <th>Type</th>
                                <th>Unit</th>
                                <th>Required</th>
                                <th>Default</th>
                                <th>Range</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($version->variables as $variable)
                                <tr>
                                    <td class="font-mono text-xs font-semibold">{{ $variable->code }}</td>
                                    <td>{{ $variable->label }}</td>
                                    <td class="text-xs text-surface-soft">{{ ucfirst($variable->data_type) }}</td>
                                    <td class="text-xs text-surface-soft">{{ $variable->unit?->code ?? '—' }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-success' => $variable->is_required, 'pill-neutral' => ! $variable->is_required])>
                                            {{ $variable->is_required ? 'Required' : 'Optional' }}
                                        </span>
                                    </td>
                                    <td class="text-xs text-surface-soft">{{ $variable->default_value ?? '—' }}</td>
                                    <td class="text-xs text-surface-soft">
                                        {{ $variable->min_value !== null ? $fmt($variable->min_value) : '−∞' }}
                                        …
                                        {{ $variable->max_value !== null ? $fmt($variable->max_value) : '+∞' }}
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            <x-card title="Conditions" :pad="false">
                @if ($version->conditions->isEmpty())
                    <p class="p-5 text-sm text-surface-soft">No conditional overrides — the base expression always runs.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Priority</th>
                                <th>Label</th>
                                <th>When</th>
                                <th>Then use</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($version->conditions as $condition)
                                <tr>
                                    <td>{{ $condition->priority }}</td>
                                    <td class="font-semibold">{{ $condition->label }}</td>
                                    <td class="font-mono text-xs">{{ $condition->condition_expression }}</td>
                                    <td class="font-mono text-xs">{{ $condition->override_expression }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-success' => $condition->is_active, 'pill-neutral' => ! $condition->is_active])>
                                            {{ $condition->is_active ? 'Active' : 'Off' }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            <x-card title="Test cases" :pad="false">
                <x-slot name="actions">
                    @can('formulas.update')
                        <form method="post" action="{{ route('formulas.versions.test', [$formula, $version]) }}">
                            @csrf
                            <button type="submit" class="btn-secondary">Run tests</button>
                        </form>
                    @endcan
                </x-slot>

                @if ($version->tests->isEmpty())
                    <p class="p-5 text-sm text-surface-soft">No test cases stored — approval will be refused until at least one passes.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Name</th>
                                <th>Inputs</th>
                                <th>Expected</th>
                                <th>Tolerance</th>
                                <th>Actual</th>
                                <th>Verdict</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($version->tests as $test)
                                <tr>
                                    <td class="font-semibold">{{ $test->name }}</td>
                                    <td class="font-mono text-xs text-surface-soft">{{ json_encode($test->inputs_json, JSON_UNESCAPED_SLASHES) }}</td>
                                    <td>{{ $fmt($test->expected_result) }}</td>
                                    <td class="text-xs text-surface-soft">{{ $fmt($test->tolerance) }}</td>
                                    <td>{{ $test->last_actual_result !== null ? $fmt($test->last_actual_result) : '—' }}</td>
                                    <td>
                                        @if ($test->last_passed === null)
                                            <span class="pill pill-neutral">Not run</span>
                                        @elseif ($test->last_passed)
                                            <span class="pill pill-success">Passed</span>
                                        @else
                                            <span class="pill pill-danger" title="{{ $test->last_error }}">Failed</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Version actions">
                @if ($isDraft)
                    <p class="mb-4 text-sm text-surface-soft">
                        Approval is refused unless every test case passes and the effective window does not overlap an approved version.
                    </p>

                    @can('formulas.approve')
                        <form method="post" action="{{ route('formulas.versions.approve', [$formula, $version]) }}" class="space-y-3">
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
                    @else
                        <p class="text-sm text-surface-soft">You do not hold <code class="font-mono text-xs">formulas.approve</code>.</p>
                    @endcan
                @elseif ($isApproved)
                    <p class="mb-4 text-sm text-surface-soft">
                        Approved versions are immutable. Clone a new draft to change the calculation.
                    </p>
                    @can('formulas.approve')
                        <form method="post" action="{{ route('formulas.versions.retire', [$formula, $version]) }}"
                              data-confirm="Retire v{{ $version->version_no }}? BOMs pinned to it will refuse to explode.">
                            @csrf
                            <button type="submit" class="btn-secondary w-full">Retire v{{ $version->version_no }}</button>
                        </form>
                    @endcan
                @else
                    <p class="text-sm text-surface-soft">This version is retired and cannot be used by a BOM.</p>
                @endif
            </x-card>

            <x-card title="Preview" subtitle="Direct calculation preview — nothing is stored by a preview.">
                <form method="post" action="{{ route('formulas.versions.preview', [$formula, $version]) }}" class="space-y-3">
                    @csrf

                    @forelse ($version->variables as $variable)
                        <div>
                            <label class="field-label" for="preview-{{ $variable->code }}">
                                {{ $variable->label }} <span class="font-mono text-xs text-surface-soft">({{ $variable->code }})</span>
                            </label>

                            <div class="flex gap-2">
                                <input id="preview-{{ $variable->code }}"
                                       name="inputs[{{ $variable->code }}][value]"
                                       type="{{ in_array($variable->data_type, ['decimal', 'integer'], true) ? 'number' : 'text' }}"
                                       @if ($variable->data_type === 'decimal') step="any" @endif
                                       value="{{ old('inputs.'.$variable->code.'.value', data_get($previewInputs, $variable->code.'.value', $variable->default_value)) }}"
                                       class="field">

                                @if ($variable->unit)
                                    <select name="inputs[{{ $variable->code }}][unit_id]" class="field w-28 shrink-0" aria-label="Unit for {{ $variable->label }}">
                                        @foreach ($units as $unit)
                                            <option value="{{ $unit->id }}"
                                                @selected((string) data_get($previewInputs, $variable->code.'.unit_id', $variable->unit_id) === (string) $unit->id)>
                                                {{ $unit->code }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-surface-soft">This formula has no inputs — it always returns a constant.</p>
                    @endforelse

                    <button type="submit" class="btn-secondary w-full">Calculate preview</button>
                </form>

                @isset($preview)
                    <div class="mt-5 rounded-xl border border-brand-500/30 bg-brand-500/5 p-4 text-sm">
                        <p class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Result</p>
                        <p class="mt-1 text-2xl font-bold text-surface-ink">
                            {{ $fmt($preview->finalResult) }} <span class="text-base font-semibold">{{ $preview->outputUnitCode }}</span>
                        </p>
                        <p class="mt-2 text-xs text-surface-soft">
                            {{ $fmt($preview->rawResult) }} raw
                            + {{ $fmt($preview->wastageAmount) }} wastage ({{ $fmt($preview->wastagePct) }}%)
                            @if ($preview->clampedMin)
                                · floored at {{ $fmt($version->min_result) }}
                            @endif
                            @if ($preview->clampedMax)
                                · capped at {{ $fmt($version->max_result) }}
                            @endif
                            · {{ ucwords(str_replace('_', ' ', $preview->roundingMode)) }} {{ $preview->precision }} dp
                        </p>
                        @if ($preview->matchedConditionLabel)
                            <p class="mt-2 text-xs">
                                Matched rule: <span class="font-semibold">{{ $preview->matchedConditionLabel }}</span>
                                → <code class="font-mono">{{ $preview->expressionUsed }}</code>
                            </p>
                        @endif
                    </div>
                @endisset
            </x-card>
        </div>
    </div>
</x-app-layout>
