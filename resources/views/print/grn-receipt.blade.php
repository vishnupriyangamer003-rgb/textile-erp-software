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
    Phase 18 — GRN Receipt (doc_type: grn_receipt), quantity-only.
    Expects: $goodsReceipt (loaded), $tpl (resolved template array)
--}}
@php
    $fmt = fn ($q) => rtrim(rtrim(number_format((float) $q, 6, '.', ''), '0'), '.');
    $brand = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)
        ->forCompany($goodsReceipt->company_id)['branding']['display_name'] ?? config('app.name');
    $status = ucfirst(str_replace('_', ' ', $goodsReceipt->status));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>GRN {{ $goodsReceipt->grn_number }}</title>
    @include('print._preset-styles')
</head>
<body class="tpl-doc preset-{{ $tpl['template_preset'] }} paper-{{ $tpl['paper_size'] }}">
    <div class="no-print" style="margin-bottom: 12px; display: flex; gap: 8px;">
        <button onclick="window.print()">Print receipt</button>
        <a href="{{ route('purchase.grns.show', $goodsReceipt) }}">Back to GRN</a>
    </div>

    <div class="tpl-sheet">
        <header class="tpl-head">
            <div class="tpl-brand">
                <div class="tpl-logo">{{ mb_substr($brand, 0, 1) }}</div>
                <div>
                    <div class="tpl-company">{{ $brand }}</div>
                    <div class="tpl-sub">{{ $goodsReceipt->branch?->name ?? 'Main Store' }} · Goods Receipt Note</div>
                </div>
            </div>
            <div class="tpl-titleblock">
                <div class="tpl-doctype">Goods Receipt Note</div>
                <div class="tpl-docno">{{ $goodsReceipt->grn_number }}</div>
            </div>
        </header>

        <div class="tpl-meta">
            <span class="tpl-pill">Date: {{ \Illuminate\Support\Carbon::parse($goodsReceipt->receipt_date)->format('d M Y') }}</span>
            <span class="tpl-pill">Status: {{ $status }}</span>
            @if ($goodsReceipt->supplier_challan_no)
                <span class="tpl-pill">Challan: {{ $goodsReceipt->supplier_challan_no }}</span>
            @endif
            @if ($goodsReceipt->vehicle_no)
                <span class="tpl-pill">Vehicle: {{ $goodsReceipt->vehicle_no }}</span>
            @endif
        </div>

        @if ($tpl['show_gst_header_fields'])
            <div class="tpl-gst">
                <span><strong>GSTIN:</strong> {{ $goodsReceipt->supplier?->tax_number ?? '—' }}</span>
                <span><strong>Supplier:</strong> {{ $goodsReceipt->supplier?->name ?? '—' }}</span>
                <span><strong>PO No:</strong> {{ $goodsReceipt->purchaseOrder?->po_number ?? '—' }}</span>
            </div>
        @endif

        <div class="tpl-parties">
            <div class="tpl-box">
                <h4>Supplier</h4>
                <p><strong>{{ $goodsReceipt->supplier?->name ?? '—' }}</strong></p>
                <p>{{ $goodsReceipt->supplier?->code ?? '' }}</p>
                <p>{{ $goodsReceipt->supplier?->address ?? '' }}</p>
            </div>
            <div class="tpl-box">
                <h4>Received At</h4>
                <p><strong>{{ $goodsReceipt->branch?->name ?? 'Main Store' }}</strong></p>
                <p>Received by: {{ $goodsReceipt->receiver?->name ?? '—' }}</p>
                @if ($goodsReceipt->posted_at)
                    <p>Posted: {{ $goodsReceipt->posted_at->format('d M Y H:i') }}</p>
                @endif
            </div>
        </div>

        @if ($tpl['template_preset'] === 'detailed_traceability')
            <div class="tpl-trace">
                <h4>Linked documents</h4>
                <div class="tpl-chain">
                    <span class="node">PO {{ $goodsReceipt->purchaseOrder?->po_number ?? '—' }}</span>
                    <span class="arrow">→</span>
                    <span class="node">GRN {{ $goodsReceipt->grn_number }}</span>
                    <span class="arrow">→</span>
                    <span class="node">Lot {{ $goodsReceipt->grn_number }}</span>
                </div>
            </div>
            <div class="tpl-qa">
                <h4>QA / hold verdict</h4>
                <span class="verdict">
                    Received {{ $fmt($goodsReceipt->items->sum('received_quantity')) }}
                    = Accepted {{ $fmt($goodsReceipt->items->sum('accepted_quantity')) }}
                    + Rejected {{ $fmt($goodsReceipt->items->sum('rejected_quantity')) }}
                    + QA Hold {{ $fmt($goodsReceipt->items->sum('held_quantity')) }}
                </span>
            </div>
        @endif

        <table class="tpl-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>SKU</th>
                    <th class="num">Received</th>
                    <th class="num">Accepted</th>
                    <th class="num">Rejected</th>
                    <th class="num">QA Hold</th>
                    <th>Unit</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($goodsReceipt->items as $i => $item)
                    <tr>
                        <td data-label="#">{{ $i + 1 }}</td>
                        <td data-label="Item">{{ $item->product?->name ?? '—' }}</td>
                        <td data-label="SKU">{{ $item->variant?->sku ?? $item->product?->code ?? '—' }}</td>
                        <td class="num" data-label="Received">{{ $fmt($item->received_quantity) }}</td>
                        <td class="num" data-label="Accepted">{{ $fmt($item->accepted_quantity) }}</td>
                        <td class="num" data-label="Rejected">{{ $fmt($item->rejected_quantity) }}</td>
                        <td class="num" data-label="QA Hold">{{ $fmt($item->held_quantity) }}</td>
                        <td data-label="Unit">{{ $item->stockUnit?->code ?? $item->unit?->code ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8">No items on this receipt.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Total</td>
                    <td class="num">{{ $fmt($goodsReceipt->items->sum('received_quantity')) }}</td>
                    <td class="num">{{ $fmt($goodsReceipt->items->sum('accepted_quantity')) }}</td>
                    <td class="num">{{ $fmt($goodsReceipt->items->sum('rejected_quantity')) }}</td>
                    <td class="num">{{ $fmt($goodsReceipt->items->sum('held_quantity')) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>

        @if ($tpl['header_note'])
            <div class="tpl-note">{{ $tpl['header_note'] }}</div>
        @endif

        <footer class="tpl-foot">
            @if ($tpl['show_qr_barcode'])
                <div class="tpl-qr">
                    @include('print._barcode', ['code' => $goodsReceipt->grn_number])
                    <div class="qrlabel">{{ $goodsReceipt->grn_number }}</div>
                </div>
            @endif
            @if ($tpl['footer_terms'])
                <div class="tpl-terms">{{ $tpl['footer_terms'] }}</div>
            @endif
            @if ($tpl['show_signature_box'])
                <div class="tpl-sign">
                    <span>Receiver's Signature</span>
                    <span>Authorized Signatory</span>
                </div>
            @endif
        </footer>
    </div>
</body>
</html>
