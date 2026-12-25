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
use App\Models\ProductionCostSheet;
use App\Models\ProductionOrder;
use App\Support\CurrentCompany;
use App\Support\Finance\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductionCostController extends Controller
{
    public function __construct(private readonly FinanceService $finance) {}

    public function index(): View
    {
        $companyId = app(CurrentCompany::class)->id();

        $orders = ProductionOrder::query()
            ->with(['product', 'stockUnit'])
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->paginate(25);

        $sheets = ProductionCostSheet::query()
            ->where('company_id', $companyId)
            ->get()
            ->keyBy('production_order_id');

        return view('finance.costing.index', compact('orders', 'sheets'));
    }

    public function store(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        abort_unless($productionOrder->company_id === app(CurrentCompany::class)->id(), 403, 'This production order belongs to another company.');

        $validated = $request->validate([
            'material_cost' => ['required', 'numeric', 'min:0'],
            'labor_cost' => ['nullable', 'numeric', 'min:0'],
            'dyeing_overhead_cost' => ['nullable', 'numeric', 'min:0'],
            'other_cost' => ['nullable', 'numeric', 'min:0'],
            'scrap_recovery' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $sheet = $this->finance->saveCostSheet($productionOrder, (int) $request->user()->id, $validated);

        return back()->with('success', "Costing saved for {$productionOrder->order_number} (Unit cost: {$sheet->unit_cost}).");
    }
}
