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
<x-app-layout :title="'Invoice ' . $invoice->invoice_number">
    <x-page-header
        :title="'Invoice ' . $invoice->invoice_number"
        :subtitle="ucfirst($invoice->invoice_type) . ' · ' . ($invoice->customer?->name ?? $invoice->supplier?->name ?? '—')"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.invoices.index') }}" class="btn-secondary">All invoices</a>
            <a href="{{ route('finance.invoices.print', $invoice) }}" target="_blank" class="btn-secondary">Print GST Invoice</a>

            @can('finance.approve')
                @if ($invoice->status === 'draft')
                    <form method="post" action="{{ route('finance.invoices.issue', $invoice) }}" class="inline">
                        @csrf
                        <button type="submit" class="btn-primary">Issue Invoice</button>
                    </form>
                @endif
                @if (in_array($invoice->status, ['draft', 'issued'], true) && (float) $invoice->paid_amount == 0)
                    <form method="post" action="{{ route('finance.invoices.cancel', $invoice) }}" class="inline">
                        @csrf
                        <button type="submit" data-confirm="Cancel invoice {{ $invoice->invoice_number }}?" class="btn-ghost text-rose-600">Cancel</button>
                    </form>
                @endif
            @endcan
        </x-slot>
    </x-page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Status</p>
            <p class="mt-1 text-lg font-bold capitalize">{{ $invoice->status }}</p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Subtotal + Tax</p>
            <p class="mt-1 font-mono text-lg font-bold">{{ number_format((float) $invoice->subtotal, 2) }} + {{ number_format((float) $invoice->tax_total, 2) }}</p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Grand Total</p>
            <p class="mt-1 font-mono text-lg font-bold">{{ number_format((float) $invoice->grand_total, 2) }}</p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Balance Due</p>
            <p class="mt-1 font-mono text-lg font-bold text-amber-600">{{ number_format($invoice->balanceDue(), 2) }}</p>
        </div>
    </div>

    <x-card title="Line Items" :pad="false">
        <div class="overflow-x-auto">
            <table class="erp-table">
                <thead>
                <tr>
                    <th>Description</th>
                    <th>HSN/SAC</th>
                    <th class="text-right">Qty</th>
                    <th class="text-right">Rate</th>
                    <th class="text-right">Tax %</th>
                    <th class="text-right">CGST</th>
                    <th class="text-right">SGST</th>
                    <th class="text-right">IGST</th>
                    <th class="text-right">Total</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($invoice->items as $item)
                    <tr>
                        <td>{{ $item->description }}</td>
                        <td class="font-mono text-xs">{{ $item->hsn_sac ?? '—' }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->quantity, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->rate, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->tax_rate, 2) }}%</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->cgst_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->sgst_amount, 2) }}</td>
                        <td class="text-right font-mono">{{ number_format((float) $item->igst_amount, 2) }}</td>
                        <td class="text-right font-mono font-semibold">{{ number_format((float) $item->line_total, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-card>
</x-app-layout>
