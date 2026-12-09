<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Job Card · {{ $order->order_number }}</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; margin: 24px; color: #111827; }
        .card { max-width: 720px; border: 2px solid #111827; border-radius: 10px; padding: 20px; }
        .code { font-family: ui-monospace, monospace; font-size: 22px; font-weight: 800; }
        table { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 13px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        th { background: #f3f4f6; }
        @media print { .no-print { display: none; } body { margin: 0; } }
    </style>
</head>
<body>
    <div class="no-print" style="margin-bottom: 14px;">
        <button onclick="window.print()">Print job card</button>
    </div>

    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start;">
            <div>
                <div style="font-size: 11px; text-transform: uppercase; color: #6b7280;">Textile ERP · Manufacturing Job Card</div>
                <div class="code">{{ $order->order_number }}</div>
            </div>
            <div style="font-size: 13px; text-align: right;">
                <div><strong>Status:</strong> {{ ucfirst(str_replace('_', ' ', $order->status)) }}</div>
                <div><strong>Planned:</strong> {{ rtrim(rtrim(number_format((float) $order->planned_quantity, 6, '.', ''), '0'), '.') }} {{ $order->stockUnit?->code }}</div>
            </div>
        </div>

        <div style="margin-top: 12px; font-size: 13px;">
            <strong>Product:</strong> {{ $order->product?->name ?? '—' }}
            @if ($order->route)
                · <strong>Route:</strong> {{ $order->route->code }}
            @endif
            @if ($order->department)
                · <strong>Dept:</strong> {{ $order->department->name }}
            @endif
        </div>

        <h3 style="margin-top: 16px; font-size: 14px;">Stages</h3>
        <table>
            <thead><tr><th>#</th><th>Stage</th><th>Status</th><th>Instructions</th></tr></thead>
            <tbody>
            @foreach ($order->stages->sortBy('sort_order') as $stage)
                <tr>
                    <td>{{ $stage->sort_order }}</td>
                    <td>{{ $stage->name }}</td>
                    <td>{{ ucfirst($stage->status) }}</td>
                    <td>{{ $stage->work_instructions ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        @if ($order->materialRequirements->isNotEmpty())
            <h3 style="margin-top: 16px; font-size: 14px;">Material Requirements</h3>
            <table>
                <thead><tr><th>Material</th><th>Required Qty</th><th>Unit</th></tr></thead>
                <tbody>
                @foreach ($order->materialRequirements as $req)
                    <tr>
                        <td>{{ $req->materialProduct?->name ?? '—' }}</td>
                        <td>{{ rtrim(rtrim(number_format((float) $req->required_stock_quantity, 6, '.', ''), '0'), '.') }}</td>
                        <td>{{ $req->stockUnit?->code ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</body>
</html>
