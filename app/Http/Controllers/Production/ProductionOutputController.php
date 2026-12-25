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

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Production\ProductionException;
use App\Support\Production\ProductionOutputService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Output receipt screen (PLAN Phase 9, doc 11.3).
 *
 * Only good quantity posts stock; the preview next to the form always shows
 * `output = allocated + balance` before and after the receipt.
 */
class ProductionOutputController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function store(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validate([
            'good_quantity' => ['nullable', 'numeric', 'gte:0'],
            'rejected_quantity' => ['nullable', 'numeric', 'gte:0'],
            'rework_quantity' => ['nullable', 'numeric', 'gte:0'],
            'scrap_quantity' => ['nullable', 'numeric', 'gte:0'],
            'godown_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $output = app(ProductionOutputService::class)
                ->recordOutput($productionOrder, $data, $request->user());
        } catch (ProductionException|InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $good = rtrim(rtrim(number_format((float) $output->good_quantity, 6, '.', ''), '0'), '.');

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Recorded {$good} good output for {$productionOrder->order_number}.");
    }

    private function denyUnlessInScope(?ProductionOrder $order): void
    {
        abort_unless(
            $order !== null && $order->company_id === $this->scope()->id(),
            403,
            'This production order belongs to another company.',
        );
    }
}
