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
    Phase 18 — Production Job Card (doc_type: production_jobcard), quantity-only.
    Expects: $order (ProductionOrder, loaded), $tpl (resolved template array)
--}}
@php
    $fmt = fn ($q) => rtrim(rtrim(number_format((float) $q, 6, '.', ''), '0'), '.');
    $brand = app(\App\Support\SuperAdmin\SuperAdminStudioResolver::class)
        ->forCompany($order->company_id)['branding']['display_name'] ?? config('app.name');
    $status = ucfirst(str_replace('_', ' ', $order->status));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Job Card · {{ $order->order_number }}</title>
    @include('print._preset-styles')
</head>
<body class="tpl-doc preset-{{ $tpl['template_preset'] }} paper-{{ $tpl['paper_size'] }}">
    <div class="no-print" style="margin-bottom: 12px; display: flex; gap: 8px;">
        <button onclick="window.print()">Print job card</button>
        <a href="{{ route('production.orders.show', $order) }}">Back to order</a>
    </div>

    <div class="tpl-sheet">
        <header class="tpl-head">
            <div class="tpl-brand">
                <div class="tpl-logo">{{ mb_substr($brand, 0, 1) }}</div>
                <div>
                    <div class="tpl-company">{{ $brand }}</div>
                    <div class="tpl-sub">{{ $order->department?->name ?? 'Production' }} · Manufacturing Job Card</div>
                </div>
            </div>
            <div class="tpl-titleblock">
                <div class="tpl-doctype">Production Job Card</div>
                <div class="tpl-docno">{{ $order->order_number }}</div>
            </div>
        </header>

        <div class="tpl-meta">
            <span class="tpl-pill">Status: {{ $status }}</span>
            <span class="tpl-pill">Planned: {{ $fmt($order->planned_quantity) }} {{ $order->stockUnit?->code }}</span>
            @if ($order->route)
                <span class="tpl-pill">Route: {{ $order->route->code }}</span>
            @endif
            <span class="tpl-pill">Method: {{ ucwords(str_replace('_', ' ', $order->method)) }}</span>
        </div>

        @if ($tpl['show_gst_header_fields'])
            <div class="tpl-gst">
                <span><strong>Product:</strong> {{ $order->product?->name ?? '—' }}</span>
                <span><strong>MO No:</strong> {{ $order->order_number }}</span>
                <span><strong>Dept:</strong> {{ $order->department?->name ?? '—' }}</span>
            </div>
        @endif

        <div class="tpl-parties">
            <div class="tpl-box">
                <h4>Product</h4>
                <p><strong>{{ $order->product?->name ?? '—' }}</strong></p>
                <p>{{ $order->variant?->sku ?? $order->product?->code ?? '' }}</p>
                <p>Planned {{ $fmt($order->planned_quantity) }} {{ $order->stockUnit?->code }}</p>
            </div>
            <div class="tpl-box">
                <h4>Route & Team</h4>
                <p>Route: <strong>{{ $order->route?->code ?? 'Default' }}</strong></p>
                <p>Department: {{ $order->department?->name ?? '—' }}</p>
                <p>Received good: {{ $fmt($order->received_good_quantity ?? 0) }} {{ $order->stockUnit?->code }}</p>
            </div>
        </div>

        @if ($tpl['template_preset'] === 'detailed_traceability')
            <div class="tpl-trace">
                <h4>Linked documents</h4>
                <div class="tpl-chain">
                    <span class="node">BOM {{ $order->bomVersion?->header?->code ?? 'default' }}</span>
                    <span class="arrow">→</span>
                    <span class="node">MO {{ $order->order_number }}</span>
                    <span class="arrow">→</span>
                    <span class="node">STAGES {{ $order->stages->count() }}</span>
                </div>
            </div>
            <div class="tpl-qa">
                <h4>Stage / quality checkpoints</h4>
                <span class="verdict">
                    {{ $order->stages->where('status', 'completed')->count() }} of {{ $order->stages->count() }} stages complete
                    @if ($order->stages->whereNotNull('quality_checkpoint')->count())
                        · {{ $order->stages->whereNotNull('quality_checkpoint')->count() }} quality checkpoint(s)
                    @endif
                </span>
            </div>
        @endif

        <table class="tpl-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Stage</th>
                    <th>Status</th>
                    <th>Instructions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($order->stages->sortBy('sort_order') as $stage)
                    <tr>
                        <td data-label="#">{{ $stage->sort_order }}</td>
                        <td data-label="Stage">{{ $stage->name }}</td>
                        <td data-label="Status">{{ ucfirst($stage->status) }}</td>
                        <td data-label="Instructions">{{ $stage->work_instructions ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4">No stages configured.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($order->materialRequirements->isNotEmpty())
            <table class="tpl-table" style="margin-top: 16px;">
                <thead>
                    <tr>
                        <th>Material</th>
                        <th class="num">Required Qty</th>
                        <th>Unit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($order->materialRequirements as $req)
                        <tr>
                            <td data-label="Material">{{ $req->product?->name ?? '—' }}</td>
                            <td class="num" data-label="Required Qty">{{ $fmt($req->required_stock_quantity) }}</td>
                            <td data-label="Unit">{{ $req->stockUnit?->code ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if ($tpl['header_note'])
            <div class="tpl-note">{{ $tpl['header_note'] }}</div>
        @endif

        <footer class="tpl-foot">
            @if ($tpl['show_qr_barcode'])
                <div class="tpl-qr">
                    @include('print._barcode', ['code' => $order->order_number])
                    <div class="qrlabel">{{ $order->order_number }}</div>
                </div>
            @endif
            @if ($tpl['footer_terms'])
                <div class="tpl-terms">{{ $tpl['footer_terms'] }}</div>
            @endif
            @if ($tpl['show_signature_box'])
                <div class="tpl-sign">
                    <span>Issued By</span>
                    <span>Floor Supervisor</span>
                    <span>Authorized Signatory</span>
                </div>
            @endif
        </footer>
    </div>
</body>
</html>
