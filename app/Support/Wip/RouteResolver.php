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

namespace App\Support\Wip;

use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderStage;
use App\Models\ProductionRoute;

/**
 * Decides WHICH route an order walks and in WHAT order (PLAN Phase 10,
 * doc 12.1 "configurable by product type, product, variant or process").
 *
 * Resolution ladder — most specific match wins:
 *
 *     variant → product → product_type → process → is_default → all → none
 *
 * Within one tier the newest route wins, so re-creating a route after a
 * mistake supersedes the old one without an extra flag.
 *
 * An order that already stores its route (decision D6) never re-resolves:
 * the stored id + copied code/name are historical fact and win even if the
 * route was renamed, deactivated or deleted afterwards (I6).
 *
 * Pure and framework-light: reads only, returns readonly value objects,
 * unit-testable without a HTTP layer.
 */
class RouteResolver
{
    /**
     * Resolve the snapshot an order walks: stored route when bound (D6),
     * else the ladder's match (suggestion), else the order's own stage
     * rows alone — the synthesized single/multi-stage route of decision D3,
     * so an order created before any route existed is still never invisible.
     */
    public function resolveFor(ProductionOrder $order): ProductionRouteSnapshot
    {
        $stages = $this->stageRows($order);

        $routeId = $order->production_route_id;

        if ($routeId !== null || $order->production_route_code !== null) {
            // Bound (D6): the order's own copies are the identity, the live
            // route row is only there to fill gaps if a copy is missing.
            $route = $routeId !== null ? ProductionRoute::query()->find($routeId) : null;

            return new ProductionRouteSnapshot(
                routeId: $routeId,
                code: $order->production_route_code ?? $route?->code,
                name: $order->production_route_name ?? $route?->name,
                bound: true,
                stages: $stages,
            );
        }

        $matched = $this->matchRoute($order);

        return new ProductionRouteSnapshot(
            routeId: $matched?->id,
            code: $matched?->code,
            name: $matched?->name,
            bound: false,
            stages: $stages,
        );
    }

    /**
     * The ladder on its own — used by `ProductionOrderService::create()` to
     * BIND a new order to the route that applies to it (D6). Returns null
     * when no route applies: the order then keeps the plain stage snapshot
     * Phase 9 already copies.
     */
    public function matchRoute(ProductionOrder $order): ?ProductionRoute
    {
        $companyId = (int) $order->company_id;

        if ($companyId <= 0) {
            return null;
        }

        $routes = ProductionRoute::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get();

        if ($routes->isEmpty()) {
            return null;
        }

        $variantId = $order->product_variant_id !== null ? (int) $order->product_variant_id : null;
        $productId = $order->product_id !== null ? (int) $order->product_id : null;
        $departmentId = $order->department_id !== null ? (int) $order->department_id : null;
        $productTypeId = $productId !== null
            ? (int) Product::query()->whereKey($productId)->value('product_type_id')
            : 0;

        $tiers = [
            // 1 — variant of exactly this order's product
            fn (ProductionRoute $route): bool => $variantId !== null
                && $route->applies_to === ProductionRoute::APPLIES_VARIANT
                && (int) $route->product_variant_id === $variantId,
            // 2 — this exact product
            fn (ProductionRoute $route): bool => $productId !== null
                && $route->applies_to === ProductionRoute::APPLIES_PRODUCT
                && (int) $route->product_id === $productId,
            // 3 — the product's type
            fn (ProductionRoute $route): bool => $productTypeId > 0
                && $route->applies_to === ProductionRoute::APPLIES_PRODUCT_TYPE
                && (int) $route->product_type_id === $productTypeId,
            // 4 — the responsible process team (doc 12.1)
            fn (ProductionRoute $route): bool => $departmentId !== null
                && $route->applies_to === ProductionRoute::APPLIES_PROCESS
                && (int) $route->department_id === $departmentId,
            // 5 — the company's default route
            fn (ProductionRoute $route): bool => $route->is_default,
            // 6 — the catch-all
            fn (ProductionRoute $route): bool => $route->applies_to === ProductionRoute::APPLIES_ALL,
        ];

        foreach ($tiers as $tier) {
            $match = $routes->first(fn (ProductionRoute $route): bool => $tier($route));

            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * The order's own stage rows, in walking order — the one sequence WIP
     * is booked against, route-bound or not.
     *
     * @return list<RouteStageRow>
     */
    public function stageRows(ProductionOrder $order): array
    {
        return ProductionOrderStage::query()
            ->where('production_order_id', $order->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (ProductionOrderStage $stage): RouteStageRow => new RouteStageRow(
                orderStageId: (int) $stage->id,
                stageId: $stage->production_stage_id !== null ? (int) $stage->production_stage_id : null,
                routeStageId: $stage->production_route_stage_id !== null
                    ? (int) $stage->production_route_stage_id
                    : null,
                name: (string) $stage->name,
                sortOrder: (int) $stage->sort_order,
                departmentId: $stage->department_id !== null ? (int) $stage->department_id : null,
                status: (string) $stage->status,
                allowsPartial: $stage->allows_partial ?? true,
                allowsRework: $stage->allows_rework ?? true,
            ))
            ->all();
    }
}
