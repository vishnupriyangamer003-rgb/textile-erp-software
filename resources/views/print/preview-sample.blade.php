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
    Phase 18 — sample preview sheet shown when the company has no document of
    the selected type yet. Uses the SAME `_preset-styles` stylesheet as the real
    print views, so the WYSIWYG preview stays honest.
    Expects: $tpl (resolved/merged template array), $docType (string)
--}}
@php
    $label = \App\Models\SuperAdmin\XDocumentTemplate::DOC_TYPES[$docType] ?? $docType;
    $sampleRows = [
        ['Cotton Blend Fabric 30s', 'CB-30S-WHT', 250, 240, 10, 'KGS'],
        ['Polyester Filament 150D', 'PF-150D-BLU', 120, 120, 0, 'KGS'],
        ['Reactive Dye — Navy', 'RD-NAVY', 18, 16, 2, 'KGS'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Preview · {{ $label }}</title>
    @include('print._preset-styles')
</head>
<body class="tpl-doc preset-{{ $tpl['template_preset'] }} paper-{{ $tpl['paper_size'] }}">
    <div class="tpl-sheet">
        <header class="tpl-head">
            <div class="tpl-brand">
                <div class="tpl-logo">T</div>
                <div>
                    <div class="tpl-company">{{ config('app.name') }}</div>
                    <div class="tpl-sub">Sample sheet · {{ $label }}</div>
                </div>
            </div>
            <div class="tpl-titleblock">
                <div class="tpl-doctype">{{ $label }}</div>
                <div class="tpl-docno">SAMPLE-0001</div>
            </div>
        </header>

        <div class="tpl-meta">
            <span class="tpl-pill">Date: {{ now()->format('d M Y') }}</span>
            <span class="tpl-pill">Status: Draft</span>
            <span class="tpl-pill">Preview</span>
        </div>

        @if ($tpl['show_gst_header_fields'])
            <div class="tpl-gst">
                <span><strong>GSTIN:</strong> 29AAAAA0000A1Z5</span>
                <span><strong>Party:</strong> Sample Textile Mills Pvt Ltd</span>
                <span><strong>Ref No:</strong> SAMPLE-0001</span>
            </div>
        @endif

        <div class="tpl-parties">
            <div class="tpl-box">
                <h4>Party</h4>
                <p><strong>Sample Textile Mills Pvt Ltd</strong></p>
                <p>SMP-001</p>
                <p>12, Weavers Street, Tirupur</p>
            </div>
            <div class="tpl-box">
                <h4>Details</h4>
                <p>Reference: <strong>SAMPLE-0001</strong></p>
                <p>Handled by: Super Admin</p>
                <p>Preview only — no data is stored.</p>
            </div>
        </div>

        @if ($tpl['template_preset'] === 'detailed_traceability')
            <div class="tpl-trace">
                <h4>Linked documents</h4>
                <div class="tpl-chain">
                    <span class="node">PO SAMPLE-0001</span>
                    <span class="arrow">→</span>
                    <span class="node">GRN SAMPLE-0001</span>
                    <span class="arrow">→</span>
                    <span class="node">LOT SAMPLE-0001</span>
                </div>
            </div>
            <div class="tpl-qa">
                <h4>Quantity verdict</h4>
                <span class="verdict">Received 388 = Accepted 376 + Rejected 12 + QA Hold 0</span>
            </div>
        @endif

        <table class="tpl-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item</th>
                    <th>SKU</th>
                    <th class="num">Qty</th>
                    <th class="num">Accepted</th>
                    <th>Unit</th>
                    @if ($tpl['show_batch_lot'])
                        <th>Roll / Batch</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($sampleRows as $i => $row)
                    <tr>
                        <td data-label="#">{{ $i + 1 }}</td>
                        <td data-label="Item">{{ $row[0] }}</td>
                        <td data-label="SKU">{{ $row[1] }}</td>
                        <td class="num" data-label="Qty">{{ $row[2] }}</td>
                        <td class="num" data-label="Accepted">{{ $row[3] }}</td>
                        <td data-label="Unit">{{ $row[5] }}</td>
                        @if ($tpl['show_batch_lot'])
                            <td data-label="Roll / Batch">ROLL-{{ str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT) }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3">Total</td>
                    <td class="num">388</td>
                    <td class="num">376</td>
                    <td></td>
                    @if ($tpl['show_batch_lot'])
                        <td></td>
                    @endif
                </tr>
            </tfoot>
        </table>

        @if ($tpl['header_note'])
            <div class="tpl-note">{{ $tpl['header_note'] }}</div>
        @endif

        <footer class="tpl-foot">
            @if ($tpl['show_qr_barcode'])
                <div class="tpl-qr">
                    @include('print._barcode', ['code' => 'SAMPLE-0001'])
                    <div class="qrlabel">SAMPLE-0001</div>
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
