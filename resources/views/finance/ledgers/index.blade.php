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
<x-app-layout title="Party Ledgers & Payments">
    <x-page-header
        title="Party Ledgers & Payments"
        subtitle="Track customer receivables, supplier payables, and record receipts or payouts against GST invoices."
    />

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Total Receivables (Customers)</p>
            <p class="mt-1 font-mono text-2xl font-bold text-emerald-600">{{ number_format($receivableTotal, 2) }}</p>
        </div>
        <div class="erp-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-surface-soft">Total Payables (Suppliers)</p>
            <p class="mt-1 font-mono text-2xl font-bold text-amber-600">{{ number_format($payableTotal, 2) }}</p>
        </div>
    </div>

    @can('finance.create')
        <x-card title="Record Payment / Receipt" class="mb-6">
            <form method="post" action="{{ route('finance.ledgers.payments.store') }}" class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @csrf
                <div>
                    <label class="field-label" for="ledger_payment_type">Type</label>
                    <select id="ledger_payment_type" name="payment_type" class="field">
                        <option value="receipt">Customer Receipt</option>
                        <option value="payout">Supplier Payout</option>
                    </select>
                </div>
                <div>
                    <label class="field-label" for="ledger_payment_date">Date</label>
                    <input id="ledger_payment_date" type="date" name="payment_date" value="{{ now()->toDateString() }}" class="field" required>
                </div>
                <div>
                    <label class="field-label" for="ledger_invoice_id">Invoice (optional)</label>
                    <select id="ledger_invoice_id" name="invoice_id" class="field">
                        <option value="">On account…</option>
                        @foreach ($openInvoices as $inv)
                            <option value="{{ $inv->id }}">{{ $inv->invoice_number }} (Due: {{ number_format($inv->balanceDue(), 2) }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="field-label" for="ledger_amount">Amount</label>
                    <input id="ledger_amount" type="number" step="0.01" min="0.01" name="amount" class="field" required>
                </div>
                <div>
                    <label class="field-label" for="ledger_mode">Mode</label>
                    <select id="ledger_mode" name="mode" class="field">
                        <option value="bank">Bank</option>
                        <option value="upi">UPI</option>
                        <option value="neft">NEFT/RTGS</option>
                        <option value="cash">Cash</option>
                        <option value="cheque">Cheque</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-primary w-full justify-center">Record</button>
                </div>
            </form>
        </x-card>
    @endcan

    <x-card title="Recent Payments" :pad="false">
        <div class="overflow-x-auto">
            <table class="erp-table">
                <thead>
                <tr>
                    <th>Payment #</th>
                    <th>Type</th>
                    <th>Party</th>
                    <th>Invoice</th>
                    <th>Date</th>
                    <th>Mode</th>
                    <th class="text-right">Amount</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td class="font-mono font-semibold">{{ $p->payment_number }}</td>
                        <td class="capitalize">{{ $p->payment_type }}</td>
                        <td>{{ $p->customer?->name ?? $p->supplier?->name ?? '—' }}</td>
                        <td class="font-mono text-xs">{{ $p->invoice?->invoice_number ?? 'On account' }}</td>
                        <td>{{ $p->payment_date?->format('d M Y') }}</td>
                        <td class="uppercase text-xs">{{ $p->mode }}</td>
                        <td class="text-right font-mono font-semibold">{{ number_format((float) $p->amount, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-6 text-center text-sm text-surface-soft">No payments recorded yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-surface-line px-4 py-3">{{ $payments->links() }}</div>
    </x-card>
</x-app-layout>
