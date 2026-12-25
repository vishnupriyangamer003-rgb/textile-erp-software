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
<x-app-layout title="New GST Invoice">
    <x-page-header
        title="New GST Invoice"
        subtitle="Build a sales or purchase tax invoice with HSN/SAC codes and automatic CGST/SGST or IGST calculation."
    >
        <x-slot name="actions">
            <a href="{{ route('finance.invoices.index') }}" class="btn-secondary">Back to invoices</a>
        </x-slot>
    </x-page-header>

    @if ($errors->any())
        <ul class="mb-4 rounded-xl border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="post" action="{{ route('finance.invoices.store') }}"
          x-data="{
              type: '{{ old('invoice_type', $defaultType) }}',
              rows: [{ product_id: '', description: '', hsn_sac: '', quantity: 1, unit_label: 'MTR', rate: 0, tax_rate: 5 }]
          }"
          class="space-y-6">
        @csrf

        <x-card title="Invoice Header">
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="field-label" for="invoice_type">Invoice Type</label>
                    <select id="invoice_type" name="invoice_type" x-model="type" class="field">
                        <option value="sales">Sales Invoice</option>
                        <option value="purchase">Purchase Invoice</option>
                    </select>
                </div>

                <div x-show="type === 'sales'">
                    <label class="field-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="field">
                        <option value="">Select customer…</option>
                        @foreach ($customers as $c)
                            <option value="{{ $c->id }}" @selected(old('customer_id') == $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div x-show="type === 'purchase'" x-cloak>
                    <label class="field-label" for="supplier_id">Supplier</label>
                    <select id="supplier_id" name="supplier_id" class="field">
                        <option value="">Select supplier…</option>
                        @foreach ($suppliers as $s)
                            <option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="field-label" for="tax_mode">GST Mode</label>
                    <select id="tax_mode" name="tax_mode" class="field">
                        <option value="cgst_sgst">Intra-State (CGST + SGST)</option>
                        <option value="igst">Inter-State (IGST)</option>
                    </select>
                </div>

                <div>
                    <label class="field-label" for="invoice_date">Invoice Date</label>
                    <input id="invoice_date" name="invoice_date" type="date" value="{{ old('invoice_date', now()->toDateString()) }}" class="field" required>
                </div>

                <div>
                    <label class="field-label" for="due_date">Due Date</label>
                    <input id="due_date" name="due_date" type="date" value="{{ old('due_date', now()->addDays(30)->toDateString()) }}" class="field">
                </div>

                <div>
                    <label class="field-label" for="notes">Notes</label>
                    <input id="notes" name="notes" type="text" value="{{ old('notes') }}" class="field" placeholder="Optional remarks">
                </div>
            </div>
        </x-card>

        <x-card title="Line Items">
            <div class="space-y-3">
                <template x-for="(row, idx) in rows" :key="idx">
                    <div class="grid gap-3 rounded-xl border border-surface-line p-3 sm:grid-cols-7">
                        <div class="sm:col-span-2">
                            <label class="field-label">Description</label>
                            <input type="text" :name="`items[${idx}][description]`" x-model="row.description" class="field" placeholder="Poplin Grey Fabric" required>
                        </div>
                        <div>
                            <label class="field-label">HSN/SAC</label>
                            <input type="text" :name="`items[${idx}][hsn_sac]`" x-model="row.hsn_sac" class="field" placeholder="5208">
                        </div>
                        <div>
                            <label class="field-label">Qty</label>
                            <input type="number" step="0.0001" min="0.0001" :name="`items[${idx}][quantity]`" x-model="row.quantity" class="field" required>
                        </div>
                        <div>
                            <label class="field-label">Rate</label>
                            <input type="number" step="0.01" min="0" :name="`items[${idx}][rate]`" x-model="row.rate" class="field" required>
                        </div>
                        <div>
                            <label class="field-label">GST %</label>
                            <input type="number" step="0.01" min="0" max="100" :name="`items[${idx}][tax_rate]`" x-model="row.tax_rate" class="field">
                        </div>
                        <div class="flex items-end">
                            <button type="button" @click="if (rows.length > 1) rows.splice(idx, 1)" class="btn-ghost text-rose-600 text-xs">Remove</button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="mt-4 flex items-center justify-between">
                <button type="button" @click="rows.push({ product_id: '', description: '', hsn_sac: '', quantity: 1, unit_label: 'MTR', rate: 0, tax_rate: 5 })" class="btn-secondary">
                    + Add Line
                </button>
                <button type="submit" class="btn-primary">Create Draft Invoice</button>
            </div>
        </x-card>
    </form>
</x-app-layout>
