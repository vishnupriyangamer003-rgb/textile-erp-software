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
    Phase 18 — Dispatch Bill / Challan (doc_type: dispatch_bill), quantity-only.
    Expects: $dispatch (loaded), $tpl (resolved template array)
--}}
@php
    $fmt = fn ($q) => rtrim(rtrim(number_format((float) $q, 6, '.', ''), '0'), '.');
    $brand = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)
        ->forCompany($dispatch->company_id)['branding']['display_name'] ?? config('app.name');
    $status = ucfirst(str_replace('_', ' ', $dispatch->status));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Dispatch Bill {{ $dispatch->dispatch_number }}</title>
    @include('print._preset-styles')
</head>
<body class="tpl-doc preset-{{ $tpl['template_preset'] }} paper-{{ $tpl['paper_size'] }}">
    <div class="no-print" style="margin-bottom: 12px; display: flex; gap: 8px;">
        <button onclick="window.print()">Print challan</button>
        <a href="{{ route('sales.dispatches.show', $dispatch) }}">Back to dispatch</a>
    </div>

    <div class="tpl-sheet">
        <header class="tpl-head">
            <div class="tpl-brand">
                <div class="tpl-logo">{{ mb_substr($brand, 0, 1) }}</div>
                <div>
                    <div class="tpl-company">{{ $brand }}</div>
                    <div class="tpl-sub">{{ $dispatch->branch?->name ?? 'Main Store' }} · Dispatch Challan</div>
                </div>
            </div>
            <div class="tpl-titleblock">
                <div class="tpl-doctype">Dispatch Bill / Challan</div>
                <div class="tpl-docno">{{ $dispatch->dispatch_number }}</div>
            </div>
        </header>

        <div class="tpl-meta">
            <span class="tpl-pill">Date: {{ \Illuminate\Support\Carbon::parse($dispatch->dispatch_date)->format('d M Y') }}</span>
            <span class="tpl-pill">Status: {{ $status }}</span>
            @if ($dispatch->vehicle_no)
                <span class="tpl-pill">Vehicle: {{ $dispatch->vehicle_no }}</span>
            @endif
            @if ($dispatch->delivery_reference)
                <span class="tpl-pill">Ref: {{ $dispatch->delivery_reference }}</span>
            @endif
        </div>

        @if ($tpl['show_gst_header_fields'])
            <div class="tpl-gst">
                <span><strong>GSTIN:</strong> {{ $dispatch->customer?->tax_number ?? '—' }}</span>
                <span><strong>Buyer:</strong> {{ $dispatch->customer?->name ?? '—' }}</span>
                <span><strong>SO No:</strong> {{ $dispatch->salesOrder?->so_number ?? '—' }}</span>
            </div>
        @endif

        <div class="tpl-parties">
            <div class="tpl-box">
                <h4>Buyer / Ship To</h4>
                <p><strong>{{ $dispatch->customer?->name ?? '—' }}</strong></p>
                <p>{{ $dispatch->customer?->code ?? '' }}</p>
                <p>{{ $dispatch->customer?->address ?? '' }}</p>
            </div>
            <div class="tpl-box">
                <h4>Dispatch Details</h4>
                <p>Sales Order: <strong>{{ $dispatch->salesOrder?->so_number ?? '—' }}</strong></p>
                <p>Dispatched by: {{ $dispatch->dispatcher?->name ?? '—' }}</p>
                @if ($dispatch->posted_at)
                    <p>Posted: {{ $dispatch->posted_at->format('d M Y H:i') }}</p>
                @endif
            </div>
        </div>

        @if ($tpl['template_preset'] === 'detailed_traceability')
            <div class="tpl-trace">
                <h4>Linked documents</h4>
                <div class="tpl-chain">
                    <span class="node">SO {{ $dispatch->salesOrder?->so_number ?? '—' }}</span>
                    <span class="arrow">→</span>
                    <span class="node">DISPATCH {{ $dispatch->dispatch_number }}</span>
                    <span class="arrow">→</span>
                    <span class="node">ROLL {{ $dispatch->items->first()?->inventoryPackage?->package_code ?? '—' }}</span>
                </div>
            </div>
            <div class="tpl-qa">
                <h4>Quantity verdict</h4>
                <span class="verdict">
                    Dispatched {{ $fmt($dispatch->items->sum('dispatched_quantity')) }}
                    across {{ $dispatch->items->count() }} line(s)
                    @if ($tpl['show_batch_lot'])
                        · rolls traced {{ $dispatch->items->whereNotNull('inventory_package_id')->count() }}
                    @endif
                </span>
            </div>
        @endif

        <table class="tpl-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>SKU</th>
                    <th class="num">Qty</th>
                    <th>Unit</th>
                    @if ($tpl['show_batch_lot'])
                        <th>Roll / Batch</th>
                    @endif
                    <th>From Address</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($dispatch->items as $i => $item)
                    <tr>
                        <td data-label="#">{{ $i + 1 }}</td>
                        <td data-label="Item">{{ $item->product?->name ?? '—' }}</td>
                        <td data-label="SKU">{{ $item->variant?->sku ?? $item->product?->code ?? '—' }}</td>
                        <td class="num" data-label="Qty">{{ $fmt($item->stock_quantity ?? $item->dispatched_quantity) }}</td>
                        <td data-label="Unit">{{ $item->stockUnit?->code ?? $item->unit?->code ?? '—' }}</td>
                        @if ($tpl['show_batch_lot'])
                            <td data-label="Roll / Batch">{{ $item->inventoryPackage?->package_code ?? '—' }}</td>
                        @endif
                        <td data-label="From Address">{{ $item->godown?->code ?? '—' }}{{ $item->location ? ' / '.$item->location->code : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7">No lines on this dispatch.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Total dispatched</td>
                    <td class="num">{{ $fmt($dispatch->items->sum('stock_quantity')) }}</td>
                    <td colspan="{{ $tpl['show_batch_lot'] ? 3 : 2 }}"></td>
                </tr>
            </tfoot>
        </table>

        @if ($tpl['header_note'])
            <div class="tpl-note">{{ $tpl['header_note'] }}</div>
        @endif

        <footer class="tpl-foot">
            @if ($tpl['show_qr_barcode'])
                <div class="tpl-qr">
                    @include('print._barcode', ['code' => $dispatch->dispatch_number])
                    <div class="qrlabel">{{ $dispatch->dispatch_number }}</div>
                </div>
            @endif
            @if ($tpl['footer_terms'])
                <div class="tpl-terms">{{ $tpl['footer_terms'] }}</div>
            @endif
            @if ($tpl['show_signature_box'])
                <div class="tpl-sign">
                    <span>Dispatched By</span>
                    <span>Received By (Driver)</span>
                    <span>Authorized Signatory</span>
                </div>
            @endif
        </footer>
    </div>
</body>
</html>
