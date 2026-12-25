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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payslip · {{ $staff->code }} · {{ $salary->period_ym }}</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; color: #111827; margin: 0; padding: 24px; background: #f9fafb; }
        .sheet { max-width: 720px; margin: 0 auto; background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 28px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111827; padding-bottom: 16px; margin-bottom: 20px; }
        .title { font-size: 20px; font-weight: 800; margin: 0; }
        .muted { font-size: 12px; color: #6b7280; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 20px; font-size: 13px; }
        .box { border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 12px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 14px; }
        th, td { border-bottom: 1px solid #e5e7eb; padding: 10px 8px; text-align: left; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: #6b7280; }
        .num { text-align: right; font-family: ui-monospace, SFMono-Regular, monospace; }
        .total { font-size: 16px; font-weight: 800; background: #f3f4f6; }
        .signs { display: flex; justify-content: space-between; margin-top: 40px; font-size: 12px; color: #6b7280; }
        .sign-line { border-top: 1px solid #9ca3af; width: 180px; padding-top: 6px; text-align: center; }
        .actions { max-width: 720px; margin: 0 auto 14px; display: flex; justify-content: flex-end; gap: 8px; }
        .btn { padding: 8px 14px; border-radius: 8px; border: 1px solid #d1d5db; background: #fff; cursor: pointer; font-size: 13px; text-decoration: none; color: #111827; }
        .btn-primary { background: #4f46e5; color: #fff; border-color: #4f46e5; }
        @media print {
            body { background: #fff; padding: 0; }
            .actions { display: none; }
            .sheet { border: none; border-radius: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <a href="{{ route('staff.salaries.index', ['period_ym' => $salary->period_ym]) }}" class="btn">Back to Payroll</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print Payslip</button>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <p class="title">{{ $staff->company?->name ?? config('app.name') }}</p>
                <p class="muted">Employee Salary Slip · Period {{ $salary->period_ym }}</p>
            </div>
            <div style="text-align: right;">
                <p style="margin: 0; font-weight: 700; font-size: 14px;">{{ $salary->paid_on ? 'PAID' : 'UNPAID' }}</p>
                <p class="muted">{{ $salary->paid_on ? 'Paid on ' . $salary->paid_on->format('d M Y') : 'Pending payout' }}</p>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <div class="muted">Employee</div>
                <div style="font-weight: 700; margin-top: 2px;">{{ $staff->name }} ({{ $staff->code }})</div>
                <div class="muted" style="margin-top: 2px;">{{ $staff->designation ?? 'Staff' }}</div>
            </div>
            <div class="box">
                <div class="muted">Reference</div>
                <div style="margin-top: 2px;">Bank / UPI: {{ $staff->bank_account_hint ?? '—' }}</div>
                <div class="muted" style="margin-top: 2px;">Recorded by: {{ $salary->creator?->name ?? 'System' }}</div>
            </div>
        </div>

        <table>
            <thead>
            <tr>
                <th>Component</th>
                <th class="num">Amount</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td>Basic Salary</td>
                <td class="num">{{ number_format((float) $salary->basic, 2) }}</td>
            </tr>
            <tr>
                <td>Allowances</td>
                <td class="num">+ {{ number_format((float) $salary->allowances, 2) }}</td>
            </tr>
            <tr>
                <td>Deductions</td>
                <td class="num">- {{ number_format((float) $salary->deductions, 2) }}</td>
            </tr>
            <tr class="total">
                <td>Net Payable</td>
                <td class="num">{{ number_format((float) $salary->net, 2) }}</td>
            </tr>
            </tbody>
        </table>

        @if ($salary->notes)
            <p class="muted">Notes: {{ $salary->notes }}</p>
        @endif

        <div class="signs">
            <div class="sign-line">Prepared By</div>
            <div class="sign-line">Employee Signature</div>
        </div>
    </div>
</body>
</html>
