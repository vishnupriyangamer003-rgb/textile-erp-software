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
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionOrder;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Production\ProductionException;
use App\Support\Production\ProductionMaterialService;
use App\Support\Production\ProductionOrderService;
use App\Support\Units\UnitConversionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Material issue / return / consumption screens (PLAN Phase 9, doc 11.4).
 *
 * The screen always shows the identity `consumed = issued - returned -
 * wastage`; this controller just validates the form shape and lets
 * ProductionMaterialService enforce the identity and the stock guards.
 */
class ProductionMaterialController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function store(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validate([
            'material_requirement_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'godown_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $requirementId = $this->requirementIdOnOrder($productionOrder, $data['material_requirement_id']);

        try {
            $issues = app(ProductionMaterialService::class)->issue($productionOrder, [
                $data + ['material_requirement_id' => $requirementId],
            ], $request->user());
        } catch (ProductionException|InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $quantity = rtrim(rtrim(number_format((float) $issues[0]->quantity, 6, '.', ''), '0'), '.');

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Issued {$quantity} to the floor against {$productionOrder->order_number}.");
    }

    public function returns(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validate([
            'material_requirement_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'godown_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $requirementId = $this->requirementIdOnOrder($productionOrder, $data['material_requirement_id']);

        try {
            $returns = app(ProductionMaterialService::class)->returnMaterials($productionOrder, [
                $data + ['material_requirement_id' => $requirementId],
            ], $request->user());
        } catch (ProductionException|InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $quantity = rtrim(rtrim(number_format((float) $returns[0]->quantity, 6, '.', ''), '0'), '.');

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Returned {$quantity} to store from {$productionOrder->order_number}.");
    }

    public function consume(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validate([
            'material_requirement_id' => ['required', 'integer', 'min:1'],
            'consumed_quantity' => ['nullable', 'numeric', 'gte:0'],
            'wastage_quantity' => ['nullable', 'numeric', 'gte:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $requirementId = $this->requirementIdOnOrder($productionOrder, $data['material_requirement_id']);

        try {
            app(ProductionMaterialService::class)->recordConsumption($productionOrder, [
                $data + ['material_requirement_id' => $requirementId],
            ], $request->user());
        } catch (ProductionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', 'Consumption recorded - issued - returned - wastage now balances.');
    }

    public function requirement(Request $request, ProductionOrder $productionOrder): RedirectResponse
    {
        $this->denyUnlessInScope($productionOrder);

        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000000'],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'stage_hint' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $requirement = app(ProductionOrderService::class)
                ->addMaterialRequirement($productionOrder, $data, $request->user());
        } catch (ProductionException|UnitConversionException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $code = $requirement->product?->code ?? 'material';

        return redirect()
            ->route('production.orders.show', $productionOrder)
            ->with('success', "Material requirement for {$code} added to {$productionOrder->order_number}.");
    }

    // ------------------------------------------------------------------ helpers

    private function requirementIdOnOrder(ProductionOrder $order, mixed $value): int
    {
        $belongs = ProductionMaterialRequirement::query()
            ->whereKey((int) $value)
            ->where('production_order_id', $order->id)
            ->exists();

        abort_unless($belongs, 404, 'That material requirement does not belong to this production order.');

        return (int) $value;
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
