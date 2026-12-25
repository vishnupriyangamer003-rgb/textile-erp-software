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
use App\Models\Product;
use App\Models\Supplier;
use App\Support\CurrentCompany;
use App\Support\Finance\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class InvoiceController extends Controller
{
    public function __construct(private readonly FinanceService $finance) {}

    public function index(Request $request): View
    {
        $companyId = app(CurrentCompany::class)->id();
        $type = (string) $request->string('type', 'all')->trim();
        $status = (string) $request->string('status', 'all')->trim();

        $query = Invoice::query()
            ->with(['customer', 'supplier'])
            ->where('company_id', $companyId);

        if (in_array($type, [Invoice::TYPE_SALES, Invoice::TYPE_PURCHASE], true)) {
            $query->where('invoice_type', $type);
        }
        if (in_array($status, [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED, Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED], true)) {
            $query->where('status', $status);
        }

        $invoices = $query->orderByDesc('invoice_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('finance.invoices.index', compact('invoices', 'type', 'status'));
    }

    public function create(Request $request): View
    {
        $companyId = app(CurrentCompany::class)->id();
        $customers = Customer::query()->where('company_id', $companyId)->orderBy('name')->get();
        $suppliers = Supplier::query()->where('company_id', $companyId)->orderBy('name')->get();
        $products = Product::query()->where('company_id', $companyId)->orderBy('name')->get();
        $defaultType = in_array($request->string('type')->toString(), [Invoice::TYPE_SALES, Invoice::TYPE_PURCHASE], true)
            ? $request->string('type')->toString()
            : Invoice::TYPE_SALES;

        return view('finance.invoices.create', compact('customers', 'suppliers', 'products', 'defaultType'));
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = app(CurrentCompany::class)->id();

        $validated = $request->validate([
            'invoice_type' => ['required', Rule::in([Invoice::TYPE_SALES, Invoice::TYPE_PURCHASE])],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'],
            'tax_mode' => ['required', Rule::in([Invoice::TAX_CGST_SGST, Invoice::TAX_IGST])],
            'customer_id' => ['nullable', 'required_if:invoice_type,sales', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'supplier_id' => ['nullable', 'required_if:invoice_type,purchase', Rule::exists('suppliers', 'id')->where('company_id', $companyId)],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['nullable', Rule::exists('products', 'id')->where('company_id', $companyId)],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.hsn_sac' => ['nullable', 'string', 'max:16'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_label' => ['nullable', 'string', 'max:20'],
            'items.*.rate' => ['required', 'numeric', 'min:0'],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $invoice = $this->finance->createInvoice($companyId, (int) $request->user()->id, $validated, $validated['items']);

        return redirect()->route('finance.invoices.show', $invoice)
            ->with('success', "GST Invoice {$invoice->invoice_number} created.");
    }

    public function show(Invoice $invoice): View
    {
        $this->denyUnlessInScope($invoice);
        $invoice->load(['customer', 'supplier', 'items.product', 'payments', 'creator']);

        return view('finance.invoices.show', compact('invoice'));
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->denyUnlessInScope($invoice);

        try {
            $this->finance->issueInvoice($invoice, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Invoice {$invoice->invoice_number} issued.");
    }

    public function cancel(Invoice $invoice): RedirectResponse
    {
        $this->denyUnlessInScope($invoice);

        try {
            $this->finance->cancelInvoice($invoice);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Invoice {$invoice->invoice_number} cancelled.");
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->denyUnlessInScope($invoice);

        if ($invoice->status !== Invoice::STATUS_DRAFT) {
            return back()->with('error', 'Only draft invoices can be deleted.');
        }

        $number = $invoice->invoice_number;
        $invoice->delete();

        return redirect()->route('finance.invoices.index')->with('success', "Draft invoice {$number} deleted.");
    }

    public function print(Invoice $invoice): View
    {
        $this->denyUnlessInScope($invoice);
        $invoice->load(['company', 'customer', 'supplier', 'items']);

        return view('finance.invoices.print', compact('invoice'));
    }

    private function denyUnlessInScope(Invoice $invoice): void
    {
        abort_unless($invoice->company_id === app(CurrentCompany::class)->id(), 403, 'This invoice belongs to another company.');
    }
}
