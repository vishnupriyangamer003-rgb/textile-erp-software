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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Tax Invoice · {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: system-ui, sans-serif; color: #111827; padding: 24px; background: #f9fafb; }
        .sheet { max-width: 820px; margin: 0 auto; background: #fff; border: 1px solid #e5e7eb; padding: 28px; border-radius: 10px; }
        .head { display: flex; justify-content: space-between; border-bottom: 2px solid #111827; padding-bottom: 12px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 13px; }
        th, td { border: 1px solid #e5e7eb; padding: 8px; text-align: left; }
        th { background: #f3f4f6; font-size: 11px; text-transform: uppercase; }
        .num { text-align: right; font-family: ui-monospace, monospace; }
        @media print { body { background: #fff; padding: 0; } .no-print { display: none; } .sheet { border: none; } }
    </style>
</head>
<body>
    <div class="no-print" style="max-width: 820px; margin: 0 auto 12px; text-align: right;">
        <button onclick="window.print()">Print Tax Invoice</button>
    </div>
    <div class="sheet">
        <div class="head">
            <div>
                <h1 style="margin: 0; font-size: 20px;">{{ $invoice->company?->name ?? config('app.name') }}</h1>
                <div style="font-size: 12px; color: #6b7280;">GST {{ ucfirst($invoice->invoice_type) }} Tax Invoice</div>
            </div>
            <div style="text-align: right;">
                <div style="font-weight: 800; font-size: 16px;">{{ $invoice->invoice_number }}</div>
                <div style="font-size: 12px; color: #6b7280;">Date: {{ $invoice->invoice_date?->format('d M Y') }}</div>
            </div>
        </div>
        <div style="font-size: 13px; margin-bottom: 12px;">
            <strong>Party:</strong> {{ $invoice->customer?->name ?? $invoice->supplier?->name ?? '—' }}
        </div>
        <table>
            <thead>
            <tr>
                <th>Description</th>
                <th>HSN/SAC</th>
                <th class="num">Qty</th>
                <th class="num">Rate</th>
                <th class="num">Taxable</th>
                <th class="num">Tax</th>
                <th class="num">Total</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->description }}</td>
                    <td>{{ $item->hsn_sac ?? '—' }}</td>
                    <td class="num">{{ number_format((float) $item->quantity, 2) }}</td>
                    <td class="num">{{ number_format((float) $item->rate, 2) }}</td>
                    <td class="num">{{ number_format((float) $item->taxable_amount, 2) }}</td>
                    <td class="num">{{ number_format((float) ($item->cgst_amount + $item->sgst_amount + $item->igst_amount), 2) }}</td>
                    <td class="num">{{ number_format((float) $item->line_total, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div style="margin-top: 16px; text-align: right; font-size: 14px;">
            <div>Subtotal: <strong>{{ number_format((float) $invoice->subtotal, 2) }}</strong></div>
            <div>Total Tax: <strong>{{ number_format((float) $invoice->tax_total, 2) }}</strong></div>
            <div>Round Off: <strong>{{ number_format((float) $invoice->round_off, 2) }}</strong></div>
            <div style="font-size: 17px; margin-top: 6px;">Grand Total: <strong>{{ number_format((float) $invoice->grand_total, 2) }}</strong></div>
        </div>
    </div>
</body>
</html>
