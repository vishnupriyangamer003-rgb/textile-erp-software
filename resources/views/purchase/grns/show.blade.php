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
    $fmt = fn (float $value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    $qaTone = fn (string $status) => match ($status) {
        'accepted' => 'pill-success',
        'hold' => 'pill-warning',
        'rejected' => 'pill-danger',
        default => 'pill-info',
    };
@endphp

<x-app-layout :title="'GRN '.$grn->grn_number">
    <x-page-header
        :title="'Goods receipt '.$grn->grn_number"
        :subtitle="$grn->supplier?->name.' · '.$grn->receipt_date?->format('d M Y')"
    >
        <x-slot name="actions">
            <a href="{{ route('purchase.grns.index') }}" class="btn-secondary">All GRNs</a>

            @if ($grn->purchaseOrder)
                <a href="{{ route('purchase.orders.show', $grn->purchaseOrder) }}" class="btn-secondary">
                    PO {{ $grn->purchaseOrder->po_number }}
                </a>
            @endif

            @if ($grn->status === 'posted')
                @can('inventory.view')
                    <a href="{{ route('inventory.movements.index', ['q' => $grn->grn_number]) }}" class="btn-secondary">
                        <x-icon name="history" :size="15" /> Stock ledger
                    </a>
                @endcan
            @endif

            @if ($grn->status === 'draft')
                @can('purchase.update')
                    <form method="post" action="{{ route('purchase.grns.post', $grn) }}">
                        @csrf
                        <button type="submit" class="btn-primary">Post GRN</button>
                    </form>
                @endcan
                @can('purchase.delete')
                    <form method="post" action="{{ route('purchase.grns.destroy', $grn) }}"
                          data-confirm="Delete draft GRN {{ $grn->grn_number }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-danger">Delete Draft</button>
                    </form>
                @endcan
            @endif
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    @php
        $hasHold = $grn->items->sum('held_quantity') > 0;
        $grnNext = $grn->status === 'draft'
            ? 'Verify accepted, held, and rejected quantities, then click Post GRN to add accepted stock to your godown.'
            : ($hasHold
                ? 'Accepted stock is in your godown. Held quantities must pass Quality Inspection before release.'
                : 'Posted to inventory ledger. Accepted stock is available in your godowns.');
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft GRN', 'posted' => 'Posted to Stock']"
        :current="$grn->status"
    />
    <x-next-action
        :message="$grnNext"
        :action-label="$grn->status === 'posted' && $hasHold ? 'Open Quality Holds' : null"
        :action-url="$grn->status === 'posted' && $hasHold ? route('quality.holds.index') : null"
        :tone="$hasHold ? 'warning' : 'success'"
    />

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Receipt details" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Status</dt>
                    <dd>
                        <span @class(['pill', 'pill-success' => $grn->status === 'posted', 'pill-neutral' => $grn->status === 'draft'])>
                            {{ ucfirst($grn->status) }}
                        </span>
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Source PO</dt>
                    <dd>
                        @if ($grn->purchaseOrder)
                            <a href="{{ route('purchase.orders.show', $grn->purchaseOrder) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                {{ $grn->purchaseOrder->po_number }}
                            </a>
                        @else
                            <span class="text-surface-soft">Standalone</span>
                        @endif
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Supplier</dt>
                    <dd class="font-semibold">{{ $grn->supplier?->code }} — {{ $grn->supplier?->name }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Branch</dt>
                    <dd>{{ $grn->branch?->name ?? 'Company-wide' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Receipt date</dt>
                    <dd>{{ $grn->receipt_date?->format('d M Y') }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Challan no.</dt>
                    <dd class="font-mono text-xs">{{ $grn->supplier_challan_no ?: '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Vehicle no.</dt>
                    <dd class="font-mono text-xs">{{ $grn->vehicle_no ?: '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Received by</dt>
                    <dd>{{ $grn->receiver?->name ?? '—' }}</dd>
                </div>
                @if ($grn->posted_at)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-surface-soft">Posted</dt>
                        <dd class="text-xs">{{ $grn->poster?->name }} · {{ $grn->posted_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif
                @if ($grn->notes)
                    <div class="border-t border-surface-line pt-3 text-surface-soft">{{ $grn->notes }}</div>
                @endif
            </dl>
        </x-card>

        <x-card title="Received lines & QA breakdown" :pad="false" class="lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th>Unit / Stock</th>
                        <th class="text-right">Received</th>
                        <th class="text-right">Accepted</th>
                        <th class="text-right">Held (QA)</th>
                        <th class="text-right">Rejected</th>
                        <th>QA</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($grn->items as $item)
                        <tr>
                            <td class="font-mono text-xs text-surface-soft">{{ $item->line_no }}</td>
                            <td>
                                <div class="font-semibold">{{ $item->product?->code }} — {{ $item->product?->name }}</div>
                                <div class="text-xs text-surface-soft">
                                    {{ \App\Models\PurchaseOrderItem::CLASSIFICATION_LABELS[$item->item_classification] ?? $item->item_classification }}
                                    @if ($item->variant)
                                        · {{ $item->variant->sku }}
                                    @endif
                                </div>
                                @if ($item->suggestedGodown)
                                    <div class="mt-1 text-xs text-surface-soft">
                                        Suggested: <span class="font-mono">{{ $item->suggestedGodown->code }}{{ $item->suggestedLocation ? ' · '.$item->suggestedLocation->code : '' }}</span>
                                        ({{ str_replace('_', ' ', (string) $item->suggestion_rule) }})
                                    </div>
                                @endif
                                @if ($item->hold_reason)
                                    <div class="mt-1 text-xs text-amber-700 dark:text-amber-300">Hold: {{ $item->hold_reason }}</div>
                                @endif
                                @if ($item->rejection_reason)
                                    <div class="mt-1 text-xs text-rose-600 dark:text-rose-400">Rejected: {{ $item->rejection_reason }}</div>
                                @endif
                            </td>
                            <td class="font-mono text-xs">
                                {{ $item->unit?->code }}
                                @if ($item->stockUnit && $item->stockUnit->id !== $item->unit_id)
                                    <div class="text-surface-soft">→ {{ $fmt((float) $item->accepted_stock_quantity) }} {{ $item->stockUnit->code }}</div>
                                @endif
                            </td>
                            <td class="num font-semibold">{{ $fmt((float) $item->received_quantity) }}</td>
                            <td class="num text-emerald-700 dark:text-emerald-300">{{ $fmt((float) $item->accepted_quantity) }}</td>
                            <td class="num text-amber-700 dark:text-amber-300">{{ $fmt((float) $item->held_quantity) }}</td>
                            <td class="num text-rose-600 dark:text-rose-400">{{ $fmt((float) $item->rejected_quantity) }}</td>
                            <td>
                                <span class="{{ $qaTone($item->quality_status) }}">{{ ucfirst($item->quality_status) }}</span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>

    <div class="mt-6">
        <x-card title="Putaway allocations & packages" :pad="false">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Line</th>
                        <th>Godown / Location</th>
                        <th class="text-right">Receipt qty</th>
                        <th class="text-right">Stock qty</th>
                        <th>Destination rule</th>
                        <th>Packages / Ledger</th>
                    </tr>
                    </thead>
                    <tbody>
                    @php($hasAllocations = false)
                    @foreach ($grn->items as $item)
                        @foreach ($item->allocations as $alloc)
                            @php($hasAllocations = true)
                            @php($audit = $overrideAudits->get($alloc->id))
                            <tr>
                                <td class="text-xs">
                                    <span class="font-mono text-surface-soft">#{{ $item->line_no }}</span>
                                    <span class="ml-1 font-semibold">{{ $item->product?->code }}</span>
                                </td>
                                <td>
                                    <span class="font-semibold">{{ $alloc->godown?->code }} — {{ $alloc->godown?->name }}</span>
                                    @if ($alloc->location)
                                        <span class="ml-1 font-mono text-xs text-surface-soft">· {{ $alloc->location->code }}</span>
                                    @endif
                                    @if ($alloc->department)
                                        <div class="text-xs text-surface-soft">Dept: {{ $alloc->department->code }}</div>
                                    @endif
                                </td>
                                <td class="num">{{ $fmt((float) $alloc->quantity) }} {{ $item->unit?->code }}</td>
                                <td class="num font-semibold">{{ $fmt((float) $alloc->stock_quantity) }} {{ $item->stockUnit?->code }}</td>
                                <td>
                                    @if ($alloc->is_override)
                                        <span class="pill pill-warning">Override</span>
                                        <div class="mt-1 text-xs text-surface-soft">{{ $alloc->override_reason }}</div>
                                        @if ($alloc->overriddenBy || $audit)
                                            <div class="text-[11px] text-surface-soft">
                                                By {{ $alloc->overriddenBy?->name ?? $audit?->user?->name }}
                                                @if ($audit)
                                                    · Audit #{{ $audit->id }}
                                                @endif
                                            </div>
                                        @endif
                                    @else
                                        <span class="pill pill-success">Suggested</span>
                                    @endif
                                </td>
                                <td class="text-xs">
                                    @if ($alloc->packages->isNotEmpty())
                                        <ul class="space-y-1">
                                            @foreach ($alloc->packages as $pkg)
                                                <li>
                                                    @if ($pkg->inventoryPackage)
                                                        <a href="{{ route('packages.show', $pkg->inventoryPackage) }}" class="font-mono font-semibold text-brand-600 hover:underline dark:text-brand-400">
                                                            {{ $pkg->package_code }}
                                                        </a>
                                                    @else
                                                        <span class="font-mono">{{ $pkg->package_code ?: 'Auto' }}</span>
                                                    @endif
                                                    <span class="text-surface-soft">
                                                        ({{ $pkg->packageType?->code }} · {{ $fmt((float) $pkg->quantity) }} {{ $item->stockUnit?->code }})
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($alloc->stockMovement)
                                        <div class="text-surface-soft">
                                            Loose ledger #{{ $alloc->stockMovement->id }}
                                        </div>
                                    @elseif ($alloc->packages->isEmpty())
                                        <span class="text-surface-soft">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                    @unless ($hasAllocations)
                        <tr>
                            <td colspan="6" class="py-6 text-center text-sm text-surface-soft">
                                No storage allocations (zero accepted quantity). Held and rejected quantities stay isolated from stock balances.
                            </td>
                        </tr>
                    @endunless
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
</x-app-layout>
