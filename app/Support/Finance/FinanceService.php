<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PartyPayment;
use App\Models\ProductionCostSheet;
use App\Models\ProductionOrder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FinanceService
{
    /**
     * Create a draft GST invoice with computed line taxes and round-off.
     *
     * @param  array<string, mixed>  $header
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function createInvoice(int $companyId, int $actorId, array $header, array $lines): Invoice
    {
        if ($lines === []) {
            throw new InvalidArgumentException('At least one invoice line is required.');
        }

        return DB::transaction(function () use ($companyId, $actorId, $header, $lines): Invoice {
            $type = $header['invoice_type'];
            $prefix = $type === Invoice::TYPE_PURCHASE ? 'PINV-' : 'INV-';
            $nextSeq = (int) Invoice::query()
                ->where('company_id', $companyId)
                ->where('invoice_type', $type)
                ->count() + 1;

            $number = $prefix.str_pad((string) $nextSeq, 6, '0', STR_PAD_LEFT);
            while (Invoice::query()->where('company_id', $companyId)->where('invoice_number', $number)->exists()) {
                $nextSeq++;
                $number = $prefix.str_pad((string) $nextSeq, 6, '0', STR_PAD_LEFT);
            }

            $taxMode = $header['tax_mode'] ?? Invoice::TAX_CGST_SGST;

            $invoice = Invoice::create([
                'company_id' => $companyId,
                'invoice_type' => $type,
                'invoice_number' => $number,
                'invoice_date' => $header['invoice_date'],
                'due_date' => $header['due_date'] ?? null,
                'status' => Invoice::STATUS_DRAFT,
                'customer_id' => $type === Invoice::TYPE_SALES ? ($header['customer_id'] ?? null) : null,
                'supplier_id' => $type === Invoice::TYPE_PURCHASE ? ($header['supplier_id'] ?? null) : null,
                'sales_order_id' => $header['sales_order_id'] ?? null,
                'purchase_order_id' => $header['purchase_order_id'] ?? null,
                'tax_mode' => $taxMode,
                'notes' => $header['notes'] ?? null,
                'created_by' => $actorId,
            ]);

            $subtotal = 0.0;
            $taxTotal = 0.0;

            foreach ($lines as $line) {
                $qty = (float) $line['quantity'];
                $rate = (float) $line['rate'];
                $taxRate = (float) ($line['tax_rate'] ?? 0);

                $taxable = round($qty * $rate, 2);
                $taxAmount = round($taxable * ($taxRate / 100), 2);

                if ($taxMode === Invoice::TAX_IGST) {
                    $cgst = 0.0;
                    $sgst = 0.0;
                    $igst = $taxAmount;
                } else {
                    $cgst = round($taxAmount / 2, 2);
                    $sgst = round($taxAmount - $cgst, 2);
                    $igst = 0.0;
                }

                $lineTotal = round($taxable + $cgst + $sgst + $igst, 2);

                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'product_id' => $line['product_id'] ?? null,
                    'description' => $line['description'],
                    'hsn_sac' => $line['hsn_sac'] ?? null,
                    'quantity' => $qty,
                    'unit_label' => $line['unit_label'] ?? null,
                    'rate' => $rate,
                    'tax_rate' => $taxRate,
                    'taxable_amount' => $taxable,
                    'cgst_amount' => $cgst,
                    'sgst_amount' => $sgst,
                    'igst_amount' => $igst,
                    'line_total' => $lineTotal,
                ]);

                $subtotal += $taxable;
                $taxTotal += ($cgst + $sgst + $igst);
            }

            $rawGrand = $subtotal + $taxTotal;
            $roundedGrand = round($rawGrand);
            $roundOff = round($roundedGrand - $rawGrand, 2);

            $invoice->update([
                'subtotal' => round($subtotal, 2),
                'tax_total' => round($taxTotal, 2),
                'round_off' => $roundOff,
                'grand_total' => $roundedGrand,
            ]);

            return $invoice->fresh('items');
        });
    }

    public function issueInvoice(Invoice $invoice, int $actorId): Invoice
    {
        if ($invoice->status !== Invoice::STATUS_DRAFT) {
            throw new InvalidArgumentException('Only draft invoices can be issued.');
        }

        $invoice->update([
            'status' => Invoice::STATUS_ISSUED,
            'issued_by' => $actorId,
            'issued_at' => now(),
        ]);

        return $invoice;
    }

    public function cancelInvoice(Invoice $invoice): Invoice
    {
        if ((float) $invoice->paid_amount > 0) {
            throw new InvalidArgumentException('Cannot cancel an invoice that already has recorded payments.');
        }

        $invoice->update(['status' => Invoice::STATUS_CANCELLED]);

        return $invoice;
    }

    /**
     * Record a customer receipt or supplier payout, updating linked invoice balance.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(int $companyId, int $actorId, array $data): PartyPayment
    {
        return DB::transaction(function () use ($companyId, $actorId, $data): PartyPayment {
            $type = $data['payment_type'];
            $prefix = $type === PartyPayment::TYPE_PAYOUT ? 'PAY-' : 'RCP-';
            $nextSeq = (int) PartyPayment::query()
                ->where('company_id', $companyId)
                ->where('payment_type', $type)
                ->count() + 1;

            $number = $prefix.str_pad((string) $nextSeq, 6, '0', STR_PAD_LEFT);
            while (PartyPayment::query()->where('company_id', $companyId)->where('payment_number', $number)->exists()) {
                $nextSeq++;
                $number = $prefix.str_pad((string) $nextSeq, 6, '0', STR_PAD_LEFT);
            }

            $invoice = null;
            if (! empty($data['invoice_id'])) {
                $invoice = Invoice::query()
                    ->where('company_id', $companyId)
                    ->lockForUpdate()
                    ->findOrFail($data['invoice_id']);

                if ($invoice->status === Invoice::STATUS_CANCELLED) {
                    throw new InvalidArgumentException('Cannot record payment against a cancelled invoice.');
                }
            }

            $payment = PartyPayment::create([
                'company_id' => $companyId,
                'payment_type' => $type,
                'payment_number' => $number,
                'payment_date' => $data['payment_date'],
                'customer_id' => $type === PartyPayment::TYPE_RECEIPT ? ($data['customer_id'] ?? $invoice?->customer_id) : null,
                'supplier_id' => $type === PartyPayment::TYPE_PAYOUT ? ($data['supplier_id'] ?? $invoice?->supplier_id) : null,
                'invoice_id' => $invoice?->id,
                'amount' => $data['amount'],
                'mode' => $data['mode'] ?? 'bank',
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actorId,
            ]);

            if ($invoice !== null) {
                $newPaid = round((float) $invoice->paid_amount + (float) $data['amount'], 2);
                $invoice->paid_amount = $newPaid;
                if ($newPaid >= (float) $invoice->grand_total && $invoice->status !== Invoice::STATUS_DRAFT) {
                    $invoice->status = Invoice::STATUS_PAID;
                }
                $invoice->save();
            }

            return $payment;
        });
    }

    /**
     * Save or update a batch costing sheet for a ProductionOrder.
     *
     * @param  array<string, mixed>  $data
     */
    public function saveCostSheet(ProductionOrder $order, int $actorId, array $data): ProductionCostSheet
    {
        $goodQty = (float) $order->received_good_quantity > 0
            ? (float) $order->received_good_quantity
            : (float) $order->planned_quantity;

        $sheet = ProductionCostSheet::query()->firstOrNew([
            'company_id' => $order->company_id,
            'production_order_id' => $order->id,
        ]);

        $sheet->fill([
            'material_cost' => (float) ($data['material_cost'] ?? 0),
            'labor_cost' => (float) ($data['labor_cost'] ?? 0),
            'dyeing_overhead_cost' => (float) ($data['dyeing_overhead_cost'] ?? 0),
            'other_cost' => (float) ($data['other_cost'] ?? 0),
            'scrap_recovery' => (float) ($data['scrap_recovery'] ?? 0),
            'good_quantity' => $goodQty,
            'notes' => $data['notes'] ?? null,
            'updated_by' => $actorId,
        ]);
        $sheet->save();

        return $sheet;
    }
}
