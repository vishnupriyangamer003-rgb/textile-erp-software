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

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventory\GodownRequest;
use App\Http\Requests\Inventory\LocationRequest;
use App\Models\DispatchItem;
use App\Models\Godown;
use App\Models\GoodsReceiptAllocation;
use App\Models\Location;
use App\Models\ProductionStageEntry;
use App\Models\SalesAllocation;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Godowns (warehouses) and the bins/racks inside them — the stock ADDRESS
 * every ledger row is posted to (doc §7, PLAN Phase 4 task 4.2).
 *
 * Company-scoped like every master: a tenant only ever sees and edits its
 * own stores, and a godown/location that already has stock history can be
 * deactivated but never deleted (the ledger FKs are RESTRICT and the history
 * must outlive it).
 */
class GodownController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $term = $request->string('q')->toString();

        $godowns = Godown::query()
            ->forCompany($this->scope()->id())
            ->with(['locations' => fn ($query) => $query->orderBy('code')])
            ->withCount('locations')
            ->when($term !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')))
            ->orderBy('code')
            ->get();

        return view('inventory.godowns.index', compact('godowns', 'term'));
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — godowns belong to a company.');
        }

        return view('inventory.godowns.create');
    }

    public function store(GodownRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();

        try {
            app(SuperAdminControlResolver::class)->assertWithinQuota(
                $companyId,
                'max_godowns',
                Godown::forCompany($companyId)->count(),
                'godown',
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        Godown::create($request->validated() + [
            'company_id' => $companyId,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('inventory.godowns.index')
            ->with('success', 'Godown created.');
    }

    public function edit(Godown $godown): View|RedirectResponse
    {
        $this->denyUnlessInScope($godown);

        return view('inventory.godowns.edit', compact('godown'));
    }

    public function update(GodownRequest $request, Godown $godown): RedirectResponse
    {
        $this->denyUnlessInScope($godown);

        $godown->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $godown->is_active),
        ]);

        return redirect()
            ->route('inventory.godowns.index')
            ->with('success', 'Godown updated.');
    }

    /**
     * A godown with stock history is never dropped — the balances and every
     * ledger row that references it must stay readable forever. Deactivate
     * instead (same rule as the other masters).
     */
    public function destroy(Godown $godown): RedirectResponse
    {
        $this->denyUnlessInScope($godown);

        $balances = StockBalance::where('godown_id', $godown->id)->count();
        $movements = StockMovement::where('godown_id', $godown->id)->count();
        $allocations = GoodsReceiptAllocation::where('godown_id', $godown->id)->count();
        $salesAllocations = SalesAllocation::where('godown_id', $godown->id)->count();
        $dispatchItems = DispatchItem::where('godown_id', $godown->id)->count();
        // PLAN Phase 10 — WIP entries remember where the material physically
        // sat (doc 12.2: godown/location stay distinct from stage/department).
        $wipEntries = ProductionStageEntry::where('godown_id', $godown->id)->count();

        if ($balances > 0 || $movements > 0 || $allocations > 0 || $salesAllocations > 0 || $dispatchItems > 0 || $wipEntries > 0) {
            return back()->with('error', "{$godown->code} already has stock, receipt, sales, or WIP history ({$balances} balance(s), {$movements} movement(s), {$allocations} GRN allocation(s), {$salesAllocations} sales allocation(s), {$dispatchItems} dispatch line(s), {$wipEntries} WIP entr(y/ies)) — deactivate it instead.");
        }

        $godown->delete();

        return redirect()->route('inventory.godowns.index')->with('success', 'Godown deleted.');
    }

    // ---------------------------------------------------------- locations

    public function storeLocation(Godown $godown, LocationRequest $request): RedirectResponse
    {
        $location = Location::create($request->validated() + [
            'company_id' => $godown->company_id,
            'godown_id' => $godown->id,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()
            ->route('inventory.godowns.index')
            ->with('success', "Location {$location->code} added to {$godown->code}.");
    }

    public function updateLocation(Location $location, LocationRequest $request): RedirectResponse
    {
        $location->update($request->validated() + [
            'is_active' => $request->boolean('is_active', $location->is_active),
        ]);

        return redirect()
            ->route('inventory.godowns.index')
            ->with('success', 'Location updated.');
    }

    public function destroyLocation(Location $location): RedirectResponse
    {
        abort_unless($location->company_id === $this->scope()->id(), 403, 'This location belongs to another company.');

        $used = StockBalance::where('location_id', $location->id)->count()
            + StockMovement::where('location_id', $location->id)->count()
            + GoodsReceiptAllocation::where('location_id', $location->id)->count()
            + SalesAllocation::where('location_id', $location->id)->count()
            + DispatchItem::where('location_id', $location->id)->count()
            + ProductionStageEntry::where('location_id', $location->id)->count();

        if ($used > 0) {
            return back()->with('error', "{$location->code} still holds stock, receipt, sales, or WIP history — deactivate it instead.");
        }

        $location->delete();

        return redirect()->route('inventory.godowns.index')->with('success', 'Location deleted.');
    }

    private function denyUnlessInScope(Godown $godown): void
    {
        abort_unless($godown->company_id === $this->scope()->id(), 403, 'This godown belongs to another company.');
    }
}
