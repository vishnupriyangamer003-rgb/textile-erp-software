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

namespace App\Http\Controllers\Units;

use App\Http\Controllers\Controller;
use App\Http\Requests\Units\ConversionRequest;
use App\Http\Requests\Units\UnitRequest;
use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Models\BomItemSubstitution;
use App\Models\BomVersion;
use App\Models\DispatchItem;
use App\Models\FormulaCalculationSnapshot;
use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptPackage;
use App\Models\InventoryPackage;
use App\Models\ProductionStageBalance;
use App\Models\ProductionStageEntry;
use App\Models\ProductionStageRejection;
use App\Models\ProductionStageTransfer;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\UnitConversion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The GLOBAL unit catalogue (doc §6.1) — deliberately not company scoped:
 * every tenant shares one measurement vocabulary, so codes are unique
 * installation-wide and deletion is refused while any conversion, product
 * setting or package still references the unit.
 */
class UnitController extends Controller
{
    public function index(Request $request): View
    {
        $term = $request->string('q')->toString();

        $categories = UnitCategory::query()
            ->with(['units' => fn ($query) => $query->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->each(function (UnitCategory $category) use ($term) {
                if ($term !== '') {
                    $category->setRelation('units', $category->units->filter(
                        fn (Unit $unit) => str_contains(strtoupper($unit->code), strtoupper($term))
                            || str_contains(strtoupper($unit->name), strtoupper($term))
                    )->values());
                }
            })
            ->filter(fn (UnitCategory $category) => $term === '' || $category->units->isNotEmpty())
            ->values();

        $conversions = UnitConversion::with(['fromUnit.category', 'toUnit.category'])
            ->orderBy('from_unit_id')
            ->orderBy('to_unit_id')
            ->get();

        // Unfiltered group list for the "define a relationship" selects — the
        // search above only narrows the catalogue tables.
        $unitGroups = UnitCategory::query()
            ->with(['units' => fn ($query) => $query->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        return view('units.index', compact('categories', 'conversions', 'unitGroups'));
    }

    public function create(): View
    {
        return view('units.create', ['categories' => UnitRequest::categories()]);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        Unit::create($request->validated() + ['is_active' => $request->boolean('is_active', true)]);

        return redirect()
            ->route('units.index')
            ->with('success', 'Unit created.');
    }

    public function edit(Unit $unit): View
    {
        return view('units.edit', ['unit' => $unit, 'categories' => UnitRequest::categories()]);
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse
    {
        $unit->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $unit->is_active),
        ]);

        return redirect()
            ->route('units.index')
            ->with('success', 'Unit updated.');
    }

    /**
     * Deletion is refused while anything references the unit — the foreign
     * keys would do the same, but the operator gets an actionable message
     * instead of a 500.
     */
    public function destroy(Unit $unit): RedirectResponse
    {
        $references = [
            'conversion' => UnitConversion::where('from_unit_id', $unit->id)
                ->orWhere('to_unit_id', $unit->id)->count(),
            'product stock unit' => ProductUnitSetting::where('stock_unit_id', $unit->id)->count(),
            'product conversion' => ProductUnitConversion::where('from_unit_id', $unit->id)
                ->orWhere('to_unit_id', $unit->id)->count(),
            'package' => InventoryPackage::where('package_type_id', $unit->id)
                ->orWhere('stock_unit_id', $unit->id)->count(),
            'purchase order line' => PurchaseOrderItem::where('unit_id', $unit->id)->count(),
            'goods receipt line' => GoodsReceiptItem::where('unit_id', $unit->id)
                ->orWhere('stock_unit_id', $unit->id)->count(),
            'goods receipt package' => GoodsReceiptPackage::where('package_type_id', $unit->id)->count(),
            'formula output unit' => FormulaVersion::where('output_unit_id', $unit->id)->count(),
            'formula variable' => FormulaVariable::where('unit_id', $unit->id)->count(),
            'formula snapshot' => FormulaCalculationSnapshot::where('output_unit_id', $unit->id)
                ->orWhere('source_output_unit_id', $unit->id)->count(),
            'BOM yield unit' => BomVersion::where('yield_unit_id', $unit->id)->count(),
            'BOM component line' => BomItem::where('unit_id', $unit->id)->count(),
            'BOM substitution' => BomItemSubstitution::where('unit_id', $unit->id)->count(),
            'BOM formula mapping' => BomItemFormulaMapping::where('unit_id', $unit->id)->count(),
            'sales order line' => SalesOrderItem::where('unit_id', $unit->id)
                ->orWhere('stock_unit_id', $unit->id)->count(),
            'dispatch line' => DispatchItem::where('unit_id', $unit->id)
                ->orWhere('stock_unit_id', $unit->id)->count(),
            // PLAN Phase 10 — WIP keeps the order's stock unit (decision D2)
            'WIP entry' => ProductionStageEntry::where('unit_id', $unit->id)->count(),
            'WIP balance' => ProductionStageBalance::where('unit_id', $unit->id)->count(),
            'stage transfer' => ProductionStageTransfer::where('unit_id', $unit->id)->count(),
            'stage rejection' => ProductionStageRejection::where('unit_id', $unit->id)->count(),
        ];

        $usedIn = collect($references)
            ->filter(fn (int $count) => $count > 0)
            ->map(fn (int $count, string $label) => $count.' '.$label.($count === 1 ? '' : 's'))
            ->implode(', ');

        if ($usedIn !== '') {
            return back()->with('error', "{$unit->code} is used in {$usedIn} — remove those first or deactivate it instead.");
        }

        $unit->delete();

        return redirect()->route('units.index')->with('success', 'Unit deleted.');
    }

    /**
     * Define a relationship between two units of the same category. BOTH
     * directions are written (factor and its reciprocal), so one definition
     * makes the pair usable from either side — the relationship row is the
     * proof that the conversion exists (doc §6.2).
     */
    public function storeConversion(ConversionRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $factor = (float) $data['factor'];

        UnitConversion::updateOrCreate(
            ['from_unit_id' => $data['from_unit_id'], 'to_unit_id' => $data['to_unit_id']],
            ['factor' => round($factor, 8), 'is_active' => true],
        );

        UnitConversion::updateOrCreate(
            ['from_unit_id' => $data['to_unit_id'], 'to_unit_id' => $data['from_unit_id']],
            ['factor' => round(1 / $factor, 8), 'is_active' => true],
        );

        $from = Unit::find($data['from_unit_id']);
        $to = Unit::find($data['to_unit_id']);

        return redirect()
            ->route('units.index')
            ->with('success', "Relationship defined: {$from->code} ↔ {$to->code}.");
    }

    /** Remove the relationship (both directions) — never a single half of it. */
    public function destroyConversion(UnitConversion $conversion): RedirectResponse
    {
        UnitConversion::where('from_unit_id', $conversion->from_unit_id)
            ->where('to_unit_id', $conversion->to_unit_id)
            ->delete();
        UnitConversion::where('from_unit_id', $conversion->to_unit_id)
            ->where('to_unit_id', $conversion->from_unit_id)
            ->delete();

        return redirect()->route('units.index')->with('success', 'Relationship removed.');
    }
}
