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

namespace App\Http\Controllers\Wip;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wip\WipRouteRequest;
use App\Http\Requests\Wip\WipRouteStageRequest;
use App\Models\Department;
use App\Models\Product;
use App\Models\ProductionRoute;
use App\Models\ProductionRouteStage;
use App\Models\ProductionStage;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Route master (PLAN Phase 10, doc 12.1).
 *
 * A route is CONFIGURATION: `ProductionOrderService::create()` snapshots
 * its stage sequence onto every new order (decision D6), so everything
 * written here only affects FUTURE orders — an in-flight order keeps the
 * copy it was built with.
 *
 * Delete guard follows the plan's wording: a route that orders reference
 * is deactivated, never removed ("used by N order(s) — deactivate it
 * instead").
 */
class WipRouteController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));

        $routes = ProductionRoute::query()
            ->where('company_id', $this->scope()->id())
            ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')))
            ->with(['variant', 'product', 'productType', 'department'])
            ->withCount(['routeStages as stage_count', 'orders as order_count'])
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        return view('wip.routes.index', [
            'routes' => $routes,
            'term' => $term,
        ]);
    }

    public function show(ProductionRoute $productionRoute): View
    {
        $this->denyUnlessInScope($productionRoute);

        $productionRoute->load([
            'routeStages' => fn ($query) => $query->orderBy('sort_order')->orderBy('id'),
            'routeStages.stage',
            'routeStages.department',
            'routeStages.dependsOn',
            'routeStages.inputUnit',
            'routeStages.outputUnit',
        ]);

        return view('wip.routes.show', [
            'productionRoute' => $productionRoute,
            'stages' => $this->configuredStages(),
            'departments' => $this->departments(),
            'units' => Unit::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('wip.routes.create', [
            'departments' => $this->departments(),
            'productTypes' => ProductType::query()
                ->where('company_id', $this->scope()->id())
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'products' => Product::query()
                ->where('company_id', $this->scope()->id())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()
                ->where('company_id', $this->scope()->id())
                ->where('is_active', true)
                ->orderBy('sku')
                ->get(['id', 'sku', 'name']),
        ]);
    }

    public function store(WipRouteRequest $request): RedirectResponse
    {
        $data = $request->normalized($request->validated());

        $route = ProductionRoute::create($data + [
            'company_id' => $this->scope()->id(),
            'created_by' => auth()->id(),
        ]);

        $this->promoteToSoleDefault($route);

        return redirect()
            ->route('wip.routes.show', $route)
            ->with('success', "Route {$route->code} created — new orders will walk it.");
    }

    public function edit(ProductionRoute $productionRoute): View
    {
        $this->denyUnlessInScope($productionRoute);

        return view('wip.routes.edit', [
            'productionRoute' => $productionRoute,
            'departments' => $this->departments(),
            'productTypes' => ProductType::query()
                ->where('company_id', $this->scope()->id())
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'products' => Product::query()
                ->where('company_id', $this->scope()->id())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()
                ->where('company_id', $this->scope()->id())
                ->where('is_active', true)
                ->orderBy('sku')
                ->get(['id', 'sku', 'name']),
        ]);
    }

    public function update(WipRouteRequest $request, ProductionRoute $productionRoute): RedirectResponse
    {
        $this->denyUnlessInScope($productionRoute);

        $data = $request->normalized($request->validated());

        $productionRoute->forceFill($data)->save();
        $this->promoteToSoleDefault($productionRoute);

        return redirect()
            ->route('wip.routes.show', $productionRoute)
            ->with('success', "Route {$productionRoute->code} updated. Orders that already copied it keep their snapshot.");
    }

    public function destroy(ProductionRoute $productionRoute): RedirectResponse
    {
        $this->denyUnlessInScope($productionRoute);

        $orderCount = $productionRoute->orders()->count();

        if ($orderCount > 0) {
            return back()->with(
                'error',
                "Cannot delete \"{$productionRoute->code}\" — used by {$orderCount} order(s). Deactivate it instead.",
            );
        }

        $code = $productionRoute->code;
        $productionRoute->delete(); // route stage rows cascade with it.

        return redirect()
            ->route('wip.routes.index')
            ->with('success', "Route {$code} removed.");
    }

    // ------------------------------------------------------- stage rows

    public function stagesStore(WipRouteStageRequest $request, ProductionRoute $productionRoute): RedirectResponse
    {
        $this->denyUnlessInScope($productionRoute);

        ProductionRouteStage::create($request->normalized($request->validated()) + [
            'company_id' => $this->scope()->id(),
            'production_route_id' => $productionRoute->id,
        ]);

        return redirect()
            ->route('wip.routes.show', $productionRoute)
            ->with('success', 'Stage added — orders created from now on will walk it.');
    }

    public function stagesUpdate(
        WipRouteStageRequest $request,
        ProductionRoute $productionRoute,
        ProductionRouteStage $productionRouteStage,
    ): RedirectResponse {
        $this->denyUnlessInScope($productionRoute);
        abort_unless(
            (int) $productionRouteStage->production_route_id === (int) $productionRoute->id,
            404,
            'That stage row belongs to a different route.',
        );

        $productionRouteStage->forceFill($request->normalized($request->validated()))->save();

        return redirect()
            ->route('wip.routes.show', $productionRoute)
            ->with('success', 'Stage updated. Orders that already copied it keep their snapshot.');
    }

    public function stagesDestroy(ProductionRoute $productionRoute, ProductionRouteStage $productionRouteStage): RedirectResponse
    {
        $this->denyUnlessInScope($productionRoute);
        abort_unless(
            (int) $productionRouteStage->production_route_id === (int) $productionRoute->id,
            404,
            'That stage row belongs to a different route.',
        );

        $productionRouteStage->delete(); // order-stage references are nullOnDelete.

        return redirect()
            ->route('wip.routes.show', $productionRoute)
            ->with('success', 'Stage removed from the route. Existing orders keep their copy.');
    }

    // ----------------------------------------------------------- helpers

    /**
     * @return Collection<int, ProductionStage>
     */
    private function configuredStages()
    {
        return ProductionStage::query()
            ->where('company_id', $this->scope()->id())
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Department>
     */
    private function departments()
    {
        return Department::query()
            ->where('company_id', $this->scope()->id())
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    /** A company has exactly one default route — promoting one retires the rest. */
    private function promoteToSoleDefault(ProductionRoute $route): void
    {
        if (! $route->is_default) {
            return;
        }

        ProductionRoute::query()
            ->where('company_id', $route->company_id)
            ->whereKeyNot($route->id)
            ->where('is_default', true)
            ->update(['is_default' => false]);
    }

    private function denyUnlessInScope(?ProductionRoute $route): void
    {
        abort_unless(
            $route !== null && $route->company_id === $this->scope()->id(),
            403,
            'This production route belongs to another company.',
        );
    }
}
