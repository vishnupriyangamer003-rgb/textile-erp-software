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

    $statusTone = [
        'draft' => 'pill-warning',
        'in_progress' => 'pill-info',
        'completed' => 'pill-success',
        'cancelled' => 'pill-danger',
    ][$order->status] ?? 'pill-neutral';

    $isDraft = $order->isDraft();
    $isInProgress = $order->isInProgress();
    $canReturn = $order->isInProgress() || $order->isCancelled();

    $godownLocations = $godowns->mapWithKeys(fn ($g) => [
        $g->id => $g->locations->map(fn ($l) => ['id' => $l->id, 'label' => $l->code.' — '.$l->name])->values(),
    ]);
@endphp

<x-app-layout :title="$order->order_number">
    <x-page-header
        :title="$order->order_number.' — '.($order->product?->name ?? 'Product')"
        subtitle="Direct manufacturing ledger: stages, issued/returned/consumed/wastage materials, and good output allocation."
    >
        <x-slot name="actions">
            <a href="{{ route('production.orders.trace', $order) }}" class="btn-secondary">Trace yarn → buyer</a>
            <a href="{{ route('production.orders.slip', $order) }}" target="_blank" class="btn-secondary">Print job card</a>
            <a href="{{ route('production.orders.index') }}" class="btn-secondary">Back to list</a>

            @can('production.update')
                @if ($isDraft)
                    <form method="post" action="{{ route('production.orders.start', $order) }}">
                        @csrf
                        <button type="submit" class="btn-primary">Start order</button>
                    </form>
                @endif

                @if ($isInProgress)
                    <form method="post" action="{{ route('production.orders.complete', $order) }}"
                          data-confirm="Complete {{ $order->order_number }}? All stages must be completed and issued materials fully accounted.">
                        @csrf
                        <button type="submit" class="btn-primary">Complete order</button>
                    </form>
                @endif

                @if ($isDraft || $isInProgress)
                    <form method="post" action="{{ route('production.orders.cancel', $order) }}"
                          data-confirm="Cancel {{ $order->order_number }}? Any bound sales requirement returns to pending.">
                        @csrf
                        <button type="submit" class="btn-secondary text-rose-600 dark:text-rose-400">Cancel order</button>
                    </form>
                @endif
            @endcan

            @can('production.delete')
                @if ($isDraft)
                    <form method="post" action="{{ route('production.orders.destroy', $order) }}"
                          data-confirm="Delete draft {{ $order->order_number }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger">Delete draft</button>
                    </form>
                @endif
            @endcan
        </x-slot>
    </x-page-header>

    @include('production._tabs')

    @php
        $moNext = match ($order->status) {
            'draft' => 'Click Start order to place the batch onto Stage 1 and unlock material issues.',
            'in_progress' => 'Issue raw materials, record consumption (consumed = issued − returned − wastage), complete all stages, and record good output.',
            'completed' => 'Manufacturing order completed and good output posted to finished goods stock.',
            default => 'Manufacturing order cancelled.',
        };
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'in_progress' => 'In Progress', 'completed' => 'Completed']"
        :current="$order->status"
    />
    <x-next-action :message="$moNext" :tone="$order->status === 'completed' ? 'success' : 'info'" />

    <p class="mb-4 max-w-3xl text-sm text-surface-soft">
        <x-help-tip term="Wastage" /> is what was used beyond plan: issued = returned + wastage + consumed, and every consumption post shows that equation on screen.
    </p>

    {{-- Summary strip --}}
    <div class="mb-6 flex flex-wrap items-center gap-2 text-sm text-surface-soft">
        <span class="pill {{ $statusTone }}">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</span>
        <span class="pill pill-neutral">{{ str_replace('_', ' ', $order->method) }}</span>
        <span>·</span>
        <span>planned <strong class="font-mono text-surface-ink">{{ $fmt($order->planned_quantity) }} {{ $order->stockUnit?->code }}</strong></span>
        <span>·</span>
        <span>good output <strong class="font-mono text-surface-ink">{{ $fmt($order->received_good_quantity) }} {{ $order->stockUnit?->code }}</strong></span>
        @if ($order->variant)
            <span>· variant <span class="font-mono text-surface-ink">{{ $order->variant->sku }}</span></span>
        @endif
        @if ($order->department)
            <span>· department <span class="text-surface-ink">{{ $order->department->name }}</span></span>
        @endif
        @if ($boundRequirement)
            <span>· shortfall <span class="text-surface-ink">{{ $boundRequirement->salesOrder?->so_number }} #{{ $boundRequirement->salesOrderItem?->line_no }}</span></span>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">

            {{-- 1. Material requirements & identity: consumed = issued - returned - wastage --}}
            <x-card title="Material requirements & floor balance"
                    subtitle="Completion requires the PLAN identity to balance for every line: issued − returned − wastage == consumed (unaccounted = 0)."
                    :pad="false">
                @if ($order->materialRequirements->isEmpty())
                    <x-empty title="No material requirements" description="No BOM items exploded. Add a manual requirement below if needed." icon="box" />
                @else
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th>Material</th>
                                <th class="text-right">Required</th>
                                <th class="text-right">Issued</th>
                                <th class="text-right">Returned</th>
                                <th class="text-right">Consumed</th>
                                <th class="text-right">Wastage <x-help-tip term="Wastage" /></th>
                                <th class="text-right">Unaccounted</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($order->materialRequirements as $req)
                                @php
                                    $issued = $req->issuedTotal();
                                    $returned = $req->returnedTotal();
                                    $consumed = $req->consumedTotal();
                                    $wastage = $req->wastageTotal();
                                    $unaccounted = $req->unaccountedQuantity();
                                @endphp
                                <tr>
                                    <td>
                                        <span class="font-semibold text-surface-ink">{{ $req->product?->name ?? '—' }}</span>
                                        <span class="block font-mono text-xs text-surface-soft">
                                            {{ $req->product?->code }} · {{ $req->source }}
                                            @if ($req->stage_hint) · {{ $req->stage_hint }} @endif
                                        </span>
                                    </td>
                                    <td class="num">
                                        {{ $fmt($req->required_stock_quantity) }}
                                        <span class="text-xs text-surface-soft">{{ $req->stockUnit?->code }}</span>
                                    </td>
                                    <td class="num">{{ $fmt($issued) }}</td>
                                    <td class="num">{{ $fmt($returned) }}</td>
                                    <td class="num">{{ $fmt($consumed) }}</td>
                                    <td class="num">{{ $fmt($wastage) }}</td>
                                    <td class="num">
                                        <span @class(['pill', 'pill-success' => abs($unaccounted) < 0.000001, 'pill-warning' => abs($unaccounted) >= 0.000001])>
                                            {{ $fmt($unaccounted) }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- Material actions --}}
                @can('production.create')
                    @if (($isInProgress || $canReturn) && $order->materialRequirements->isNotEmpty())
                        <div class="grid gap-4 border-t border-surface-line bg-surface-muted/30 p-5 md:grid-cols-3"
                             x-data="{
                                 locationsByGodown: @js($godownLocations),
                                 issueGodown: '{{ $godowns->first()?->id ?? '' }}',
                                 returnGodown: '{{ $godowns->first()?->id ?? '' }}'
                             }">

                            @if ($isInProgress)
                                <form method="post" action="{{ route('production.materials.store', $order) }}" class="space-y-3 rounded-xl border border-surface-line bg-surface-card p-4">
                                    @csrf
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-surface-soft">Issue material</h3>
                                    <select name="material_requirement_id" class="field py-1.5 text-xs" required aria-label="Material to issue">
                                        @foreach ($order->materialRequirements as $req)
                                            <option value="{{ $req->id }}">{{ $req->product?->code }} — {{ $req->product?->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="quantity" step="0.000001" min="0.000001" required placeholder="Quantity" class="field py-1.5 text-xs" aria-label="Quantity to issue">
                                    <select name="godown_id" x-model="issueGodown" class="field py-1.5 text-xs" required aria-label="Issue godown">
                                        @foreach ($godowns as $g)
                                            <option value="{{ $g->id }}">{{ $g->code }} — {{ $g->name }}</option>
                                        @endforeach
                                    </select>
                                    <select name="location_id" class="field py-1.5 text-xs" aria-label="Issue location">
                                        <option value="">Godown root (no bin)</option>
                                        <template x-for="loc in (locationsByGodown[issueGodown] || [])" :key="loc.id">
                                            <option :value="loc.id" x-text="loc.label"></option>
                                        </template>
                                    </select>
                                    <button type="submit" class="btn-primary w-full py-1.5 text-xs">Issue to floor</button>
                                </form>
                            @endif

                            @if ($canReturn)
                                <form method="post" action="{{ route('production.materials.returns', $order) }}" class="space-y-3 rounded-xl border border-surface-line bg-surface-card p-4">
                                    @csrf
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-surface-soft">Return to store</h3>
                                    <select name="material_requirement_id" class="field py-1.5 text-xs" required aria-label="Material to return">
                                        @foreach ($order->materialRequirements as $req)
                                            <option value="{{ $req->id }}">{{ $req->product?->code }} — {{ $req->product?->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="quantity" step="0.000001" min="0.000001" required placeholder="Return qty" class="field py-1.5 text-xs" aria-label="Quantity to return">
                                    <select name="godown_id" x-model="returnGodown" class="field py-1.5 text-xs" required aria-label="Return godown">
                                        @foreach ($godowns as $g)
                                            <option value="{{ $g->id }}">{{ $g->code }} — {{ $g->name }}</option>
                                        @endforeach
                                    </select>
                                    <select name="location_id" class="field py-1.5 text-xs" aria-label="Return location">
                                        <option value="">Godown root (no bin)</option>
                                        <template x-for="loc in (locationsByGodown[returnGodown] || [])" :key="loc.id">
                                            <option :value="loc.id" x-text="loc.label"></option>
                                        </template>
                                    </select>
                                    <button type="submit" class="btn-secondary w-full py-1.5 text-xs">Return to store</button>
                                </form>
                            @endif

                            @if ($isInProgress)
                                <form method="post" action="{{ route('production.materials.consume', $order) }}" class="space-y-3 rounded-xl border border-surface-line bg-surface-card p-4">
                                    @csrf
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-surface-soft">Record consumption</h3>
                                    <select name="material_requirement_id" class="field py-1.5 text-xs" required aria-label="Material consumed">
                                        @foreach ($order->materialRequirements as $req)
                                            <option value="{{ $req->id }}">{{ $req->product?->code }} — {{ $req->product?->name }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" name="consumed_quantity" step="0.000001" min="0" placeholder="Consumed qty" class="field py-1.5 text-xs" aria-label="Consumed quantity">
                                    <input type="number" name="wastage_quantity" step="0.000001" min="0" placeholder="Wastage qty" class="field py-1.5 text-xs" aria-label="Wastage quantity">
                                    <input type="text" name="notes" placeholder="Notes (optional)" class="field py-1.5 text-xs" aria-label="Notes for this consumption">
                                    <button type="submit" class="btn-secondary w-full py-1.5 text-xs">Book consumption</button>
                                </form>
                            @endif
                        </div>
                    @endif

                    @if ($isDraft || $isInProgress)
                        <div class="border-t border-surface-line p-5">
                            <form method="post" action="{{ route('production.materials.requirement', $order) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="min-w-[180px] flex-1">
                                    <label class="field-label text-xs">Add manual material requirement</label>
                                    <select name="product_id" class="field py-1.5 text-xs" required aria-label="Product for the manual requirement">
                                        @foreach ($components as $comp)
                                            <option value="{{ $comp->id }}">{{ $comp->code }} — {{ $comp->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="w-28">
                                    <label class="field-label text-xs">Quantity</label>
                                    <input type="number" name="quantity" step="0.000001" min="0.000001" required class="field py-1.5 text-xs" placeholder="Qty" aria-label="Manual requirement quantity">
                                </div>
                                <div class="w-32">
                                    <label class="field-label text-xs">Unit</label>
                                    <select name="unit_id" class="field py-1.5 text-xs" aria-label="Manual requirement unit">
                                        <option value="">Default</option>
                                        @foreach ($units as $u)
                                            <option value="{{ $u->id }}">{{ $u->code }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <button type="submit" class="btn-secondary py-1.5 text-xs">Add requirement</button>
                            </form>
                        </div>
                    @endif
                @endcan
            </x-card>

            {{-- 2. Output receipt & excess allocation preview: output = allocated + balance --}}
            <x-card title="Output receipt & allocation"
                    subtitle="Good output enters stock immediately; order-based orders allocate claims first and leave any excess in balance stock."
                    :pad="false">
                <div class="grid gap-3 border-b border-surface-line bg-surface-muted/40 px-5 py-4 sm:grid-cols-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Good received</p>
                        <p class="mt-0.5 font-mono text-lg font-bold text-surface-ink">{{ $fmt($preview['good_received']) }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Allocated to sales</p>
                        <p class="mt-0.5 font-mono text-lg font-bold text-brand-600 dark:text-brand-400">{{ $fmt($preview['allocated']) }}</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-surface-soft">Balance stock (excess)</p>
                        <p class="mt-0.5 font-mono text-lg font-bold text-emerald-600 dark:text-emerald-400">{{ $fmt($preview['balance']) }}</p>
                    </div>
                </div>

                @can('production.create')
                    @if ($isInProgress)
                        <form method="post" action="{{ route('production.outputs.store', $order) }}"
                              x-data="{ locationsByGodown: @js($godownLocations), godownId: '{{ $godowns->first()?->id ?? '' }}' }"
                              class="grid gap-3 border-b border-surface-line p-5 sm:grid-cols-6">
                            @csrf
                            <div>
                                <label class="field-label text-xs">Good qty</label>
                                <input type="number" name="good_quantity" step="0.000001" min="0" value="0" class="field py-1.5 text-xs" aria-label="Good output quantity">
                            </div>
                            <div>
                                <label class="field-label text-xs">Rejected</label>
                                <input type="number" name="rejected_quantity" step="0.000001" min="0" value="0" class="field py-1.5 text-xs" aria-label="Rejected quantity">
                            </div>
                            <div>
                                <label class="field-label text-xs">Rework</label>
                                <input type="number" name="rework_quantity" step="0.000001" min="0" value="0" class="field py-1.5 text-xs" aria-label="Rework quantity">
                            </div>
                            <div>
                                <label class="field-label text-xs">Scrap</label>
                                <input type="number" name="scrap_quantity" step="0.000001" min="0" value="0" class="field py-1.5 text-xs" aria-label="Scrap quantity">
                            </div>
                            <div>
                                <label class="field-label text-xs">FG godown</label>
                                <select name="godown_id" x-model="godownId" class="field py-1.5 text-xs" required aria-label="Finished goods godown">
                                    @foreach ($godowns as $g)
                                        <option value="{{ $g->id }}">{{ $g->code }} — {{ $g->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="field-label text-xs">Location</label>
                                <select name="location_id" class="field py-1.5 text-xs" aria-label="Finished goods location">
                                    <option value="">Godown root</option>
                                    <template x-for="loc in (locationsByGodown[godownId] || [])" :key="loc.id">
                                        <option :value="loc.id" x-text="loc.label"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="sm:col-span-6 flex justify-end">
                                <button type="submit" class="btn-primary py-1.5 text-xs">Record output</button>
                            </div>
                        </form>
                    @endif
                @endcan

                @if ($order->outputs->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="erp-table">
                            <thead>
                            <tr>
                                <th class="text-right">Good</th>
                                <th class="text-right">Rejected</th>
                                <th class="text-right">Rework</th>
                                <th class="text-right">Scrap</th>
                                <th>Destination</th>
                                <th>Allocations</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($order->outputs as $output)
                                <tr>
                                    <td class="num font-semibold">{{ $fmt($output->good_quantity) }}</td>
                                    <td class="num text-rose-600 dark:text-rose-400">{{ $fmt($output->rejected_quantity) }}</td>
                                    <td class="num text-amber-600 dark:text-amber-400">{{ $fmt($output->rework_quantity) }}</td>
                                    <td class="num text-surface-soft">{{ $fmt($output->scrap_quantity) }}</td>
                                    <td class="text-surface-soft">
                                        {{ $output->godown?->code ?? '—' }}@if ($output->location) / {{ $output->location->code }} @endif
                                    </td>
                                    <td>
                                        @forelse ($output->allocations as $alloc)
                                            <span class="pill pill-info">
                                                {{ $alloc->salesOrder?->so_number }}: {{ $fmt($alloc->allocated_quantity) }}
                                            </span>
                                        @empty
                                            <span class="text-xs text-surface-soft">Balance stock</span>
                                        @endforelse
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            {{-- Job cards / spec sheets (PLAN 2.1 attach & drop) --}}
            <x-attach-drop
                title="Job cards & spec sheets"
                attachable-type="production_order"
                :attachable-id="$order->id"
                :attachments="$order->attachments"
                :store-route="route('production.attachments.store')"
                download-route="production.attachments.download"
                destroy-route="production.attachments.destroy"
                :can-upload="auth()->user()?->can('production.update') ?? false"
                :can-delete="auth()->user()?->can('production.update') ?? false"
            />
        </div>

        {{-- Right column: Stages snapshot & sales claims --}}
        <div class="space-y-6">
            <x-card title="Order stages" subtitle="Snapshotted at creation; all stages must be completed before closing the order.">
                <ul class="divide-y divide-surface-line">
                    @foreach ($order->stages as $stage)
                        <li class="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                            <div class="min-w-0">
                                <p class="font-semibold text-surface-ink">{{ $stage->name }}</p>
                                <p class="font-mono text-xs text-surface-soft">Order #{{ $stage->sort_order }}</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-2">
                                @if ($stage->status === 'completed')
                                    <span class="pill pill-success">Completed</span>
                                @else
                                    <span class="pill pill-warning">Pending</span>
                                    @can('production.update')
                                        @if ($isInProgress)
                                            <form method="post" action="{{ route('production.orders.stages.complete', [$order, $stage]) }}">
                                                @csrf
                                                <button type="submit" class="btn-secondary py-1 text-xs">Done</button>
                                            </form>
                                        @endif
                                    @endcan
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-card>

            <x-card title="Sales claims">
                @if ($preview['links'] === [])
                    <p class="text-sm text-surface-soft">Stock-based order — all good output goes directly to balance stock.</p>
                @else
                    <ul class="divide-y divide-surface-line">
                        @foreach ($preview['links'] as $link)
                            <li class="py-3 first:pt-0 last:pb-0 text-sm">
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-surface-ink">{{ $link['so_number'] }} · line {{ $link['line_no'] }}</span>
                                    <span class="font-mono text-xs text-surface-soft">
                                        {{ $fmt($link['allocated_quantity']) }} / {{ $fmt($link['linked_quantity']) }}
                                    </span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
    </div>
</x-app-layout>
