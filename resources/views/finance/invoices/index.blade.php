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
<x-app-layout title="GST Invoices">
    <x-page-header
        title="GST Invoices"
        subtitle="Sales and purchase tax invoices with CGST/SGST & IGST breakdowns and payment tracking."
    >
        <x-slot name="actions">
            @can('finance.create')
                <a href="{{ route('finance.invoices.create', ['type' => 'sales']) }}" class="btn-primary">
                    <x-icon name="plus" :size="16" /> New Sales Invoice
                </a>
                <a href="{{ route('finance.invoices.create', ['type' => 'purchase']) }}" class="btn-secondary">
                    New Purchase Invoice
                </a>
            @endcan
        </x-slot>
    </x-page-header>

    <x-card :pad="false">
        <div class="border-b border-surface-line p-4">
            <form method="get" class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="field-label" for="type">Type</label>
                    <select id="type" name="type" class="field py-1.5">
                        <option value="all" @selected($type === 'all')>All</option>
                        <option value="sales" @selected($type === 'sales')>Sales</option>
                        <option value="purchase" @selected($type === 'purchase')>Purchase</option>
                    </select>
                </div>
                <div>
                    <label class="field-label" for="status">Status</label>
                    <select id="status" name="status" class="field py-1.5">
                        <option value="all" @selected($status === 'all')>All</option>
                        <option value="draft" @selected($status === 'draft')>Draft</option>
                        <option value="issued" @selected($status === 'issued')>Issued</option>
                        <option value="paid" @selected($status === 'paid')>Paid</option>
                        <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
                    </select>
                </div>
                <button type="submit" class="btn-secondary">Filter</button>
            </form>
        </div>

        @if ($invoices->isEmpty())
            <x-empty
                title="No invoices yet"
                description="Create a GST sales or purchase invoice to track tax and party balances."
                icon="document"
            />
        @else
            <div class="overflow-x-auto">
                <table class="erp-table">
                    <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Type</th>
                        <th>Party</th>
                        <th>Date</th>
                        <th class="text-right">Tax</th>
                        <th class="text-right">Grand Total</th>
                        <th class="text-right">Balance Due</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td class="font-mono font-semibold">
                                <a href="{{ route('finance.invoices.show', $invoice) }}" class="text-brand-600 hover:underline">
                                    {{ $invoice->invoice_number }}
                                </a>
                            </td>
                            <td class="capitalize text-sm">{{ $invoice->invoice_type }}</td>
                            <td class="text-sm">{{ $invoice->customer?->name ?? $invoice->supplier?->name ?? '—' }}</td>
                            <td class="text-sm">{{ $invoice->invoice_date?->format('d M Y') }}</td>
                            <td class="text-right font-mono text-sm">{{ number_format((float) $invoice->tax_total, 2) }}</td>
                            <td class="text-right font-mono text-sm font-semibold">{{ number_format((float) $invoice->grand_total, 2) }}</td>
                            <td class="text-right font-mono text-sm">{{ number_format($invoice->balanceDue(), 2) }}</td>
                            <td>
                                <span @class([
                                    'badge-green' => $invoice->status === 'paid',
                                    'badge-blue' => $invoice->status === 'issued',
                                    'badge-amber' => $invoice->status === 'draft',
                                    'badge-rose' => $invoice->status === 'cancelled',
                                ])>{{ ucfirst($invoice->status) }}</span>
                            </td>
                            <td class="text-right">
                                <a href="{{ route('finance.invoices.show', $invoice) }}" class="btn-ghost px-2 py-1 text-xs">View</a>
                                <a href="{{ route('finance.invoices.print', $invoice) }}" target="_blank" class="btn-ghost px-2 py-1 text-xs">Print</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-surface-line px-4 py-3">{{ $invoices->links() }}</div>
        @endif
    </x-card>
</x-app-layout>
