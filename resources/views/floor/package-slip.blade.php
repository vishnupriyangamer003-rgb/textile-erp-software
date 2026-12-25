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
    <title>Package Slip · {{ $package->package_code }}</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; margin: 24px; color: #111827; }
        .slip { max-width: 420px; border: 2px solid #111827; border-radius: 10px; padding: 18px; }
        .code { font-family: ui-monospace, monospace; font-size: 24px; font-weight: 800; letter-spacing: 0.05em; }
        .meta { margin-top: 12px; font-size: 13px; line-height: 1.5; }
        .bars { margin: 14px 0; display: flex; gap: 2px; height: 42px; align-items: stretch; }
        .bar { background: #111827; }
        body.thermal .slip { max-width: 3.7in; border-width: 1px; padding: 10px; }
        @media print {
            .no-print { display: none; }
            body { margin: 0; }
            body.thermal { width: 4in; }
        }
        @page { size: auto; }
    </style>
</head>
<body class="{{ request('format') === 'thermal' ? 'thermal' : '' }}">
    <div class="no-print" style="margin-bottom: 14px; display: flex; gap: 8px;">
        <button onclick="window.print()">Print slip</button>
        <a href="{{ request()->fullUrlWithQuery(['format' => request('format') === 'thermal' ? 'a4' : 'thermal']) }}"
           style="padding: 2px 8px; border: 1px solid #d1d5db; text-decoration: none; color: #111827;">
            {{ request('format') === 'thermal' ? 'Switch to Standard' : '4×6 Thermal Mode' }}
        </a>
    </div>

    <div class="slip">
        <div style="font-size: 11px; text-transform: uppercase; color: #6b7280;">Textile ERP · Roll / Package Label</div>
        <div class="code">{{ $package->package_code }}</div>

        {{-- Deterministic visual barcode bars from package_code bytes --}}
        <div class="bars" aria-label="Barcode {{ $package->package_code }}">
            @foreach (str_split($package->package_code) as $ch)
                @php($w = (ord($ch) % 3) + 1)
                <span class="bar" style="width: {{ $w * 2 }}px;"></span>
                <span style="width: 2px;"></span>
                <span class="bar" style="width: {{ ((ord($ch) >> 2) % 2) + 1 }}px;"></span>
                <span style="width: 3px;"></span>
            @endforeach
        </div>

        <div class="meta">
            <div><strong>Product:</strong> {{ $package->product?->name ?? '—' }} ({{ $package->product?->code ?? '—' }})</div>
            @if ($package->variant)
                <div><strong>Variant:</strong> {{ $package->variant->sku }}</div>
            @endif
            <div><strong>Qty:</strong> {{ rtrim(rtrim(number_format((float) $package->available_quantity, 6, '.', ''), '0'), '.') }} {{ $package->stockUnit?->code ?? '' }}</div>
            <div><strong>Location:</strong> {{ $godown?->code ?? 'Unaddressed' }}{{ $location ? ' / '.$location->code : '' }}</div>
            <div><strong>Status:</strong> {{ ucfirst($package->status) }}</div>
        </div>
    </div>
</body>
</html>
