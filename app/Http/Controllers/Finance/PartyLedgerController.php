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

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PartyPayment;
use App\Models\Supplier;
use App\Support\CurrentCompany;
use App\Support\Finance\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class PartyLedgerController extends Controller
{
    public function __construct(private readonly FinanceService $finance) {}

    public function index(Request $request): View
    {
        $companyId = app(CurrentCompany::class)->id();

        $payments = PartyPayment::query()
            ->with(['customer', 'supplier', 'invoice'])
            ->where('company_id', $companyId)
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate(25);

        $customers = Customer::query()->where('company_id', $companyId)->orderBy('name')->get();
        $suppliers = Supplier::query()->where('company_id', $companyId)->orderBy('name')->get();
        $openInvoices = Invoice::query()
            ->where('company_id', $companyId)
            ->where('status', Invoice::STATUS_ISSUED)
            ->orderByDesc('id')
            ->get();

        $receivableTotal = (float) Invoice::query()
            ->where('company_id', $companyId)
            ->where('invoice_type', Invoice::TYPE_SALES)
            ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PAID])
            ->get()
            ->sum(fn (Invoice $inv) => $inv->balanceDue());

        $payableTotal = (float) Invoice::query()
            ->where('company_id', $companyId)
            ->where('invoice_type', Invoice::TYPE_PURCHASE)
            ->whereIn('status', [Invoice::STATUS_ISSUED, Invoice::STATUS_PAID])
            ->get()
            ->sum(fn (Invoice $inv) => $inv->balanceDue());

        return view('finance.ledgers.index', compact(
            'payments',
            'customers',
            'suppliers',
            'openInvoices',
            'receivableTotal',
            'payableTotal',
        ));
    }

    public function storePayment(Request $request): RedirectResponse
    {
        $companyId = app(CurrentCompany::class)->id();

        $validated = $request->validate([
            'payment_type' => ['required', Rule::in([PartyPayment::TYPE_RECEIPT, PartyPayment::TYPE_PAYOUT])],
            'payment_date' => ['required', 'date'],
            'customer_id' => ['nullable', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'supplier_id' => ['nullable', Rule::exists('suppliers', 'id')->where('company_id', $companyId)],
            'invoice_id' => ['nullable', Rule::exists('invoices', 'id')->where('company_id', $companyId)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'mode' => ['required', Rule::in(PartyPayment::MODES)],
            'reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $payment = $this->finance->recordPayment($companyId, (int) $request->user()->id, $validated);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('finance.ledgers.index')
            ->with('success', "Payment {$payment->payment_number} recorded.");
    }
}
