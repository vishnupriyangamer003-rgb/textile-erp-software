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
{{--
    Phase 18 — Purchase Order Slip (doc_type: purchase_slip), quantity-only.
    Expects: $purchaseOrder (loaded), $tpl (resolved template array)
--}}
@php
    $fmt = fn ($q) => rtrim(rtrim(number_format((float) $q, 6, '.', ''), '0'), '.');
    $brand = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)
        ->forCompany($purchaseOrder->company_id)['branding']['display_name'] ?? config('app.name');
    $status = ucfirst(str_replace('_', ' ', $purchaseOrder->status));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>PO Slip {{ $purchaseOrder->po_number }}</title>
    @include('print._preset-styles')
</head>
<body class="tpl-doc preset-{{ $tpl['template_preset'] }} paper-{{ $tpl['paper_size'] }}">
    <div class="no-print" style="margin-bottom: 12px; display: flex; gap: 8px;">
        <button onclick="window.print()">Print PO slip</button>
        <a href="{{ route('purchase.orders.show', $purchaseOrder) }}">Back to PO</a>
    </div>

    <div class="tpl-sheet">
        <header class="tpl-head">
            <div class="tpl-brand">
                <div class="tpl-logo">{{ mb_substr($brand, 0, 1) }}</div>
                <div>
                    <div class="tpl-company">{{ $brand }}</div>
                    <div class="tpl-sub">{{ $purchaseOrder->branch?->name ?? 'Main Store' }} · Purchase Order Slip</div>
                </div>
            </div>
            <div class="tpl-titleblock">
                <div class="tpl-doctype">Purchase Order</div>
                <div class="tpl-docno">{{ $purchaseOrder->po_number }}</div>
            </div>
        </header>

        <div class="tpl-meta">
            <span class="tpl-pill">Ordered: {{ \Illuminate\Support\Carbon::parse($purchaseOrder->order_date)->format('d M Y') }}</span>
            <span class="tpl-pill">Status: {{ $status }}</span>
            @if ($purchaseOrder->expected_date)
                <span class="tpl-pill">Expected: {{ \Illuminate\Support\Carbon::parse($purchaseOrder->expected_date)->format('d M Y') }}</span>
            @endif
            @if ($purchaseOrder->reference)
                <span class="tpl-pill">Ref: {{ $purchaseOrder->reference }}</span>
            @endif
        </div>

        @if ($tpl['show_gst_header_fields'])
            <div class="tpl-gst">
                <span><strong>GSTIN:</strong> {{ $purchaseOrder->supplier?->tax_number ?? '—' }}</span>
                <span><strong>Supplier:</strong> {{ $purchaseOrder->supplier?->name ?? '—' }}</span>
                <span><strong>PO No:</strong> {{ $purchaseOrder->po_number }}</span>
            </div>
        @endif

        <div class="tpl-parties">
            <div class="tpl-box">
                <h4>Supplier</h4>
                <p><strong>{{ $purchaseOrder->supplier?->name ?? '—' }}</strong></p>
                <p>{{ $purchaseOrder->supplier?->code ?? '' }}</p>
                <p>{{ $purchaseOrder->supplier?->address ?? '' }}</p>
            </div>
            <div class="tpl-box">
                <h4>Deliver To</h4>
                <p><strong>{{ $purchaseOrder->branch?->name ?? 'Main Store' }}</strong></p>
                <p>Expected: {{ $purchaseOrder->expected_date ? \Illuminate\Support\Carbon::parse($purchaseOrder->expected_date)->format('d M Y') : '—' }}</p>
                @if ($purchaseOrder->approved_at)
                    <p>Approved: {{ $purchaseOrder->approved_at->format('d M Y H:i') }}</p>
                @endif
            </div>
        </div>

        @if ($tpl['template_preset'] === 'detailed_traceability')
            <div class="tpl-trace">
                <h4>Linked documents</h4>
                <div class="tpl-chain">
                    <span class="node">PO {{ $purchaseOrder->po_number }}</span>
                    <span class="arrow">→</span>
                    <span class="node">GRN {{ $purchaseOrder->goodsReceipts->first()?->grn_number ?? 'pending' }}</span>
                    <span class="arrow">→</span>
                    <span class="node">QC {{ $purchaseOrder->goodsReceipts->first()?->grn_number ?? 'pending' }}</span>
                </div>
            </div>
            <div class="tpl-qa">
                <h4>Receipt progress</h4>
                <span class="verdict">
                    Ordered {{ $fmt($purchaseOrder->items->sum('ordered_quantity')) }}
                    · Received {{ $fmt($purchaseOrder->items->sum('received_quantity')) }}
                    · Accepted {{ $fmt($purchaseOrder->items->sum('accepted_quantity')) }}
                </span>
            </div>
        @endif

        <table class="tpl-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>SKU</th>
                    <th>Class</th>
                    <th class="num">Ordered</th>
                    <th class="num">Received</th>
                    <th>Unit</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($purchaseOrder->items as $i => $item)
                    <tr>
                        <td data-label="#">{{ $i + 1 }}</td>
                        <td data-label="Item">{{ $item->product?->name ?? '—' }}</td>
                        <td data-label="SKU">{{ $item->variant?->sku ?? $item->product?->code ?? '—' }}</td>
                        <td data-label="Class">{{ ucwords(str_replace('_', ' ', $item->item_classification)) }}</td>
                        <td class="num" data-label="Ordered">{{ $fmt($item->ordered_quantity) }}</td>
                        <td class="num" data-label="Received">{{ $fmt($item->received_quantity) }}</td>
                        <td data-label="Unit">{{ $item->unit?->code ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">No items on this order.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4">Total</td>
                    <td class="num">{{ $fmt($purchaseOrder->items->sum('ordered_quantity')) }}</td>
                    <td class="num">{{ $fmt($purchaseOrder->items->sum('received_quantity')) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        @if ($purchaseOrder->notes)
            <div class="tpl-note">{{ $purchaseOrder->notes }}</div>
        @elseif ($tpl['header_note'])
            <div class="tpl-note">{{ $tpl['header_note'] }}</div>
        @endif

        <footer class="tpl-foot">
            @if ($tpl['show_qr_barcode'])
                <div class="tpl-qr">
                    @include('print._barcode', ['code' => $purchaseOrder->po_number])
                    <div class="qrlabel">{{ $purchaseOrder->po_number }}</div>
                </div>
            @endif
            @if ($tpl['footer_terms'])
                <div class="tpl-terms">{{ $tpl['footer_terms'] }}</div>
            @endif
            @if ($tpl['show_signature_box'])
                <div class="tpl-sign">
                    <span>Prepared By</span>
                    <span>Authorized Signatory</span>
                </div>
            @endif
        </footer>
    </div>
</body>
</html>
