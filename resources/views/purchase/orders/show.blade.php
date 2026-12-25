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
    $tone = match ($po->status) {
        'approved', 'received' => 'pill-success',
        'submitted' => 'pill-info',
        'partially_received' => 'pill-warning',
        'cancelled' => 'pill-danger',
        default => 'pill-neutral',
    };
    $fmt = fn (float $value) => rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    $canReceive = crudEnabled() && in_array($po->status, ['approved', 'partially_received'], true);
@endphp

<x-app-layout :title="'PO '.$po->po_number">
    <x-page-header
        :title="'Purchase order '.$po->po_number"
        :subtitle="$po->supplier?->name.' · '.$po->order_date?->format('d M Y')"
    >
        <x-slot name="actions">
            <a href="{{ route('purchase.orders.index') }}" class="btn-secondary">All POs</a>

            @if ($po->status === 'draft')
                @can('purchase.update')
                    <a href="{{ route('purchase.orders.edit', $po) }}" class="btn-secondary">
                        <x-icon name="pencil" :size="15" /> Edit
                    </a>
                    <form method="post" action="{{ route('purchase.orders.submit', $po) }}">
                        @csrf
                        <button type="submit" class="btn-primary">Submit</button>
                    </form>
                @endcan
            @endif

            @if (in_array($po->status, ['draft', 'submitted'], true))
                @can('purchase.approve')
                    <form method="post" action="{{ route('purchase.orders.approve', $po) }}">
                        @csrf
                        <button type="submit" class="btn-primary">Approve</button>
                    </form>
                @endcan
            @endif

            @if ($canReceive)
                @can('purchase.create')
                    <a href="{{ route('purchase.grns.create', ['purchase_order_id' => $po->id]) }}" class="btn-primary">
                        <x-icon name="plus" :size="15" /> Create GRN
                    </a>
                @endcan
                @can('purchase.update')
                    <form method="post" action="{{ route('purchase.orders.close', $po) }}"
                          data-confirm="Short-close PO {{ $po->po_number }}? Remaining pending quantities will be closed.">
                        @csrf
                        <button type="submit" class="btn-secondary">Short-Close</button>
                    </form>
                @endcan
            @endif

            @if (in_array($po->status, ['draft', 'submitted', 'approved'], true) && ! $po->hasChildren())
                @can('purchase.update')
                    <form method="post" action="{{ route('purchase.orders.cancel', $po) }}"
                          data-confirm="Cancel PO {{ $po->po_number }}?">
                        @csrf
                        <button type="submit" class="btn-danger">Cancel</button>
                    </form>
                @endcan
            @endif

            @if ($po->status === 'draft' && ! $po->hasChildren())
                @can('purchase.delete')
                    <form method="post" action="{{ route('purchase.orders.destroy', $po) }}"
                          data-confirm="Delete draft PO {{ $po->po_number }}?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn-icon-danger" title="Delete draft" aria-label="Delete draft">
                            <x-icon name="trash" :size="16" />
                        </button>
                    </form>
                @endcan
            @endif
        </x-slot>
    </x-page-header>

    @include('purchase._tabs')

    @php
        $poNext = match ($po->status) {
            'draft' => 'Review quantities and click Submit (or Approve if you have permission) before receiving goods.',
            'submitted' => 'Awaiting manager approval before goods can be received at the store.',
            'approved', 'partially_received' => 'Approved for receiving — create a Goods Receipt (GRN) when supplier stock arrives.',
            'received', 'closed' => 'All ordered quantities are closed or received.',
            default => 'This purchase order is cancelled.',
        };
    @endphp
    <x-status-stepper
        :steps="['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'partially_received' => 'Receiving', 'received' => 'Received']"
        :current="$po->status"
    />
    <x-next-action
        :message="$poNext"
        :action-label="$canReceive ? 'Create GRN' : null"
        :action-url="$canReceive ? route('purchase.grns.create', ['purchase_order_id' => $po->id]) : null"
        :tone="$canReceive ? 'success' : 'info'"
    >
        <x-help-tip term="Short-Close" meaning="Closes remaining pending quantities on a partially received PO without cancelling already-posted GRNs." />
    </x-next-action>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Order details" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Status</dt>
                    <dd><span class="{{ $tone }}">{{ ucfirst(str_replace('_', ' ', $po->status)) }}</span></dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Supplier</dt>
                    <dd class="font-semibold">{{ $po->supplier?->code }} — {{ $po->supplier?->name }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Branch</dt>
                    <dd>{{ $po->branch?->name ?? 'Company-wide' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Order date</dt>
                    <dd>{{ $po->order_date?->format('d M Y') }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Expected date</dt>
                    <dd>{{ $po->expected_date?->format('d M Y') ?? '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Reference</dt>
                    <dd class="font-mono text-xs">{{ $po->reference ?: '—' }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-surface-soft">Created by</dt>
                    <dd>{{ $po->creator?->name ?? '—' }}</dd>
                </div>
                @if ($po->submitted_at)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-surface-soft">Submitted</dt>
                        <dd class="text-xs">{{ $po->submitter?->name }} · {{ $po->submitted_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif
                @if ($po->approved_at)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-surface-soft">Approved</dt>
                        <dd class="text-xs">{{ $po->approver?->name }} · {{ $po->approved_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif
                @if ($po->closed_at)
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-surface-soft">Closed</dt>
                        <dd class="text-xs">{{ $po->closer?->name }} · {{ $po->closed_at->format('d M Y H:i') }}</dd>
                    </div>
                @endif
                @if ($po->notes)
                    <div class="border-t border-surface-line pt-3 text-surface-soft">{{ $po->notes }}</div>
                @endif
            </dl>
        </x-card>

        <x-card title="Ordered lines & receipt progress" :pad="false" class="lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>#</th>
                        <th>Product / Classification</th>
                        <th>Unit</th>
                        <th class="text-right">Ordered</th>
                        <th class="text-right">Accepted</th>
                        <th class="text-right">Held</th>
                        <th class="text-right">Rejected</th>
                        <th class="text-right">Pending</th>
                        <th>Target</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($po->items as $item)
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
                                @if ($item->specifications)
                                    <div class="text-xs text-surface-soft">{{ $item->specifications }}</div>
                                @endif
                            </td>
                            <td class="font-mono text-xs">{{ $item->unit?->code }}</td>
                            <td class="num font-semibold">{{ $fmt((float) $item->ordered_quantity) }}</td>
                            <td class="num text-emerald-700 dark:text-emerald-300">{{ $fmt((float) $item->accepted_quantity) }}</td>
                            <td class="num text-amber-700 dark:text-amber-300">{{ $fmt((float) $item->held_quantity) }}</td>
                            <td class="num text-rose-600 dark:text-rose-400">{{ $fmt((float) $item->rejected_quantity) }}</td>
                            <td class="num font-semibold">{{ $fmt($item->pendingQuantity()) }}</td>
                            <td class="text-xs text-surface-soft">
                                @if ($item->targetGodown)
                                    {{ $item->targetGodown->code }}{{ $item->targetLocation ? ' · '.$item->targetLocation->code : '' }}
                                @else
                                    Auto
                                @endif
                            </td>
                            <td>
                                <span class="pill pill-neutral">{{ ucfirst(str_replace('_', ' ', $item->status)) }}</span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>

    <div class="mt-6">
        <x-card title="Goods receipts against this PO" :pad="false">
            @if ($po->goodsReceipts->isEmpty())
                <div class="p-6 text-center text-sm text-surface-soft">
                    No goods receipts recorded against this order yet.
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="erp-table">
                        <thead>
                        <tr>
                            <th>GRN number</th>
                            <th>Receipt date</th>
                            <th>Challan / Vehicle</th>
                            <th>Status</th>
                            <th>Received by</th>
                            <th class="text-right">View</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($po->goodsReceipts as $grn)
                            <tr>
                                <td class="font-mono text-xs font-semibold">
                                    <a href="{{ route('purchase.grns.show', $grn) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                                        {{ $grn->grn_number }}
                                    </a>
                                </td>
                                <td class="text-xs text-surface-soft">{{ $grn->receipt_date?->format('d M Y') }}</td>
                                <td class="text-xs text-surface-soft">{{ collect([$grn->supplier_challan_no, $grn->vehicle_no])->filter()->implode(' · ') ?: '—' }}</td>
                                <td>
                                    <span @class(['pill', 'pill-success' => $grn->status === 'posted', 'pill-neutral' => $grn->status === 'draft'])>
                                        {{ ucfirst($grn->status) }}
                                    </span>
                                </td>
                                <td class="text-xs text-surface-soft">{{ $grn->receiver?->name ?? '—' }}</td>
                                <td class="text-right">
                                    <a href="{{ route('purchase.grns.show', $grn) }}" class="btn-icon" aria-label="View {{ $grn->grn_number }}">
                                        <x-icon name="eye" :size="16" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>
</x-app-layout>
