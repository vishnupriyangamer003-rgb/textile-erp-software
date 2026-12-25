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
<x-app-layout title="Route {{ $productionRoute->code }}">
    <x-page-header
        title="{{ $productionRoute->code }} — {{ $productionRoute->name }}"
        subtitle="Orders copy this stage sequence at creation. Editing it never rewrites an order that already started."
    >
        <x-slot name="actions">
            <a href="{{ route('wip.routes.index') }}" class="btn-secondary">All routes</a>
            @can('wip.update')
                <a href="{{ route('wip.routes.edit', $productionRoute) }}" class="btn-secondary">Edit route</a>
            @endcan
        </x-slot>
    </x-page-header>

    @include('wip._tabs')

    <x-next-action
        message="New orders that match this product, variant or type copy this stage sequence when they are created. Editing it now never rewrites an order that already started."
        :action-label="auth()->user()?->can('wip.update') ? 'Edit route' : null"
        :action-url="auth()->user()?->can('wip.update') ? route('wip.routes.edit', $productionRoute) : null"
        tone="info"
    />

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        A <x-help-tip term="Stage" /> is one step of the route — orders snapshot the whole sequence at creation, so later edits only touch future orders.
    </p>

    @php
        $appliesLabel = match ($productionRoute->applies_to) {
            \App\Models\ProductionRoute::APPLIES_VARIANT => 'Variant: '.($productionRoute->variant?->sku ?? '—'),
            \App\Models\ProductionRoute::APPLIES_PRODUCT => 'Product: '.($productionRoute->product?->name ?? '—'),
            \App\Models\ProductionRoute::APPLIES_PRODUCT_TYPE => 'Type: '.($productionRoute->productType?->name ?? '—'),
            \App\Models\ProductionRoute::APPLIES_PROCESS => 'Process: '.($productionRoute->department?->name ?? '—'),
            default => 'Everything (catch-all)',
        };
    @endphp

    <div class="mb-6 grid gap-4 rounded-lg border border-surface-line bg-surface-card p-4 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <p class="field-label">Applies to</p>
            <p class="text-sm font-semibold text-surface-ink">{{ $appliesLabel }}</p>
        </div>
        <div>
            <p class="field-label">Default route</p>
            <p class="text-sm font-semibold text-surface-ink">{{ $productionRoute->is_default ? 'Yes — used when nothing more specific matches' : 'No' }}</p>
        </div>
        <div>
            <p class="field-label">Status</p>
            <p class="text-sm font-semibold {{ $productionRoute->is_active ? 'text-emerald-600 dark:text-emerald-400' : 'text-surface-soft' }}">
                {{ $productionRoute->is_active ? 'Active' : 'Inactive' }}
            </p>
        </div>
        <div>
            <p class="field-label">Orders built from it</p>
            <p class="text-sm font-semibold text-surface-ink">{{ $productionRoute->orders()->count() }}</p>
        </div>
    </div>

    @if ($productionRoute->description)
        <p class="mb-6 text-sm text-surface-soft">{{ $productionRoute->description }}</p>
    @endif

    <x-card title="Stage sequence" :pad="false">
        @if ($productionRoute->routeStages->isEmpty())
            <x-empty
                title="No stages yet"
                description="Add the first stage below — orders created afterwards will walk the sequence in order."
                icon="route"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th class="w-20">Order</th>
                        <th>Stage</th>
                        <th>Department</th>
                        <th>Depends on</th>
                        <th>Work instructions</th>
                        <th>Quality checkpoint</th>
                        <th class="text-center">Partial</th>
                        <th class="text-center">Rework</th>
                        <th class="text-center">Active</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($productionRoute->routeStages as $row)
                        @php
                            $formId = 'route-stage-form-'.$row->id;
                            // A dependency may only point at an EARLIER row (acyclic by construction).
                            $earlierRows = $productionRoute->routeStages
                                ->filter(fn ($candidate) => $candidate->sort_order < $row->sort_order && $candidate->id !== $row->id);
                        @endphp
                        <tr>
                            <td>
                                @can('wip.update')
                                    <input type="number" form="{{ $formId }}" name="sort_order" value="{{ $row->sort_order }}"
                                           min="0" max="1000" class="field py-1 text-right font-mono text-xs" required aria-label="Sort order">
                                @else
                                    <span class="num">{{ $row->sort_order }}</span>
                                @endcan
                            </td>
                            <td class="min-w-[150px]">
                                @can('wip.update')
                                    <select form="{{ $formId }}" name="production_stage_id" class="field py-1 text-xs" required aria-label="Stage">
                                        @foreach ($stages as $stage)
                                            <option value="{{ $stage->id }}" @selected($row->production_stage_id === $stage->id)>
                                                {{ $stage->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="font-semibold">{{ $row->stage?->name ?? '—' }}</span>
                                @endcan
                            </td>
                            <td class="min-w-[150px]">
                                @can('wip.update')
                                    <select form="{{ $formId }}" name="department_id" class="field py-1 text-xs" aria-label="Department">
                                        <option value="">Any department</option>
                                        @foreach ($departments as $department)
                                            <option value="{{ $department->id }}" @selected($row->department_id === $department->id)>
                                                {{ $department->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="text-surface-soft">{{ $row->department?->name ?? 'Any' }}</span>
                                @endcan
                            </td>
                            <td class="min-w-[150px]">
                                @can('wip.update')
                                    <select form="{{ $formId }}" name="depends_on_route_stage_id" class="field py-1 text-xs" aria-label="Depends on">
                                        <option value="">None</option>
                                        @foreach ($earlierRows as $earlier)
                                            <option value="{{ $earlier->id }}" @selected($row->depends_on_route_stage_id === $earlier->id)>
                                                {{ $earlier->sort_order }} — {{ $earlier->stage?->name ?? 'Stage' }}
                                            </option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="text-surface-soft">
                                        @if ($row->dependsOn)
                                            {{ $row->dependsOn->sort_order }} — {{ $row->dependsOn->stage?->name ?? 'Stage' }}
                                        @else
                                            None
                                        @endif
                                    </span>
                                @endcan
                            </td>
                            <td class="min-w-[220px]">
                                @can('wip.update')
                                    <input type="text" form="{{ $formId }}" name="work_instructions" value="{{ $row->work_instructions }}"
                                           class="field py-1 text-xs" maxlength="500" placeholder="—" aria-label="Work instructions">
                                @else
                                    <span class="text-surface-soft">{{ $row->work_instructions ?? '—' }}</span>
                                @endcan
                            </td>
                            <td class="min-w-[170px]">
                                @can('wip.update')
                                    <input type="text" form="{{ $formId }}" name="quality_checkpoint" value="{{ $row->quality_checkpoint }}"
                                           class="field py-1 text-xs" maxlength="100" placeholder="—" aria-label="Quality checkpoint">
                                @else
                                    <span class="text-surface-soft">{{ $row->quality_checkpoint ?? '—' }}</span>
                                @endcan
                            </td>
                            <td class="text-center">
                                @can('wip.update')
                                    <input type="hidden" form="{{ $formId }}" name="allows_partial" value="0">
                                    <input type="checkbox" form="{{ $formId }}" name="allows_partial" value="1"
                                           class="h-4 w-4 rounded border-surface-line text-brand-600" @checked($row->allows_partial) aria-label="Allows partial completion">
                                @else
                                    {{ $row->allows_partial ? 'Yes' : 'No' }}
                                @endcan
                            </td>
                            <td class="text-center">
                                @can('wip.update')
                                    <input type="hidden" form="{{ $formId }}" name="allows_rework" value="0">
                                    <input type="checkbox" form="{{ $formId }}" name="allows_rework" value="1"
                                           class="h-4 w-4 rounded border-surface-line text-brand-600" @checked($row->allows_rework) aria-label="Allows rework">
                                @else
                                    {{ $row->allows_rework ? 'Yes' : 'No' }}
                                @endcan
                            </td>
                            <td class="text-center">
                                @can('wip.update')
                                    <input type="hidden" form="{{ $formId }}" name="is_active" value="0">
                                    <input type="checkbox" form="{{ $formId }}" name="is_active" value="1"
                                           class="h-4 w-4 rounded border-surface-line text-brand-600" @checked($row->is_active) aria-label="Active">
                                @else
                                    {{ $row->is_active ? 'Yes' : 'No' }}
                                @endcan
                            </td>
                            <td>
                                <div class="flex items-center justify-end gap-1.5">
                                    @can('wip.update')
                                        <form id="{{ $formId }}" method="post" action="{{ route('wip.routes.stages.update', [$productionRoute, $row]) }}">
                                            @csrf
                                            @method('PUT')
                                            <button type="submit" class="btn-secondary py-1 text-xs">Save</button>
                                        </form>

                                        <form method="post" action="{{ route('wip.routes.stages.destroy', [$productionRoute, $row]) }}"
                                              data-confirm="Remove {{ $row->stage?->name ?? 'this stage' }} from route {{ $productionRoute->code }}? Existing orders keep their copy.">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    title="Remove {{ $row->stage?->name ?? 'stage' }}"
                                                    aria-label="Remove {{ $row->stage?->name ?? 'stage' }}"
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

    @can('wip.create')
        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2"></div>
            <div>
                <x-card title="Add stage">
                    <form method="post" action="{{ route('wip.routes.stages.store', $productionRoute) }}" class="space-y-4">
                        @csrf
                        <x-select-field label="Stage" name="production_stage_id" required
                                        placeholder="Choose a stage…"
                                        :options="$stages->filter(fn ($stage) => ! $productionRoute->routeStages->contains('production_stage_id', $stage->id))->mapWithKeys(fn ($stage) => [$stage->id => $stage->name])->all()" />
                        <x-text-field label="Sort order" name="sort_order" type="number" min="0" max="1000"
                                      value="{{ old('sort_order', ($productionRoute->routeStages->max('sort_order') ?? 0) + 10) }}" required />
                        <div>
                            <label for="stage_department_id" class="field-label">Department (optional)</label>
                            <select id="stage_department_id" name="department_id" class="field">
                                <option value="">Any department</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}">{{ $department->code }} — {{ $department->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('department_id')" class="mt-1" />
                        </div>
                        <div>
                            <label for="stage_depends_on" class="field-label">Depends on (optional)</label>
                            <select id="stage_depends_on" name="depends_on_route_stage_id" class="field">
                                <option value="">None</option>
                                @foreach ($productionRoute->routeStages as $existing)
                                    <option value="{{ $existing->id }}">{{ $existing->sort_order }} — {{ $existing->stage?->name ?? 'Stage' }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('depends_on_route_stage_id')" class="mt-1" />
                        </div>
                        <x-text-field label="Work instructions" name="work_instructions" placeholder="Check warp tension…" />
                        <x-text-field label="Quality checkpoint" name="quality_checkpoint" placeholder="Selvedge intact" />
                        <div class="flex items-center gap-6 pt-1">
                            <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                                <input type="hidden" name="allows_partial" value="0">
                                <input type="checkbox" name="allows_partial" value="1"
                                       class="h-4 w-4 rounded border-surface-line text-brand-600" @checked(old('allows_partial', '1') === '1')>
                                <span class="text-sm font-semibold text-surface-ink">Partial completion</span>
                            </label>
                            <label class="inline-flex cursor-pointer items-center gap-2.5 select-none">
                                <input type="hidden" name="allows_rework" value="0">
                                <input type="checkbox" name="allows_rework" value="1"
                                       class="h-4 w-4 rounded border-surface-line text-brand-600" @checked(old('allows_rework', '1') === '1')>
                                <span class="text-sm font-semibold text-surface-ink">Rework allowed</span>
                            </label>
                        </div>
                        <button type="submit" class="btn-primary w-full">Add stage</button>
                    </form>
                </x-card>
            </div>
        </div>
    @endcan
</x-app-layout>
