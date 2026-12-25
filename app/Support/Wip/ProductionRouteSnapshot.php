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

/**
 * Resolved route identity + the ordered stage sequence an order walks
 * (PLAN Phase 10, §10.3). A readonly value object — never a table, so it
 * can be built in memory for tests without touching the database.
 *
 * `bound` says the order already STORES the route (decision D6: id +
 * code/name copies), which is the only case where the identity is
 * historical fact; an unbound snapshot may name the route the ladder
 * matched (`bound = false`) as a suggestion for binding later.
 *
 * The stage rows always come from `production_order_stages` — the order's
 * own snapshot — so a route edited after the order started can never
 * change what this snapshot reports (I6).
 */
final readonly class ProductionRouteSnapshot
{
    /**
     * @param  list<RouteStageRow>  $stages  in (sort_order, id) order
     */
    public function __construct(
        public ?int $routeId,
        public ?string $code,
        public ?string $name,
        public bool $bound,
        public array $stages,
    ) {}

    /** True when the order has no stage rows at all (should not happen). */
    public function isEmpty(): bool
    {
        return $this->stages === [];
    }

    /** The stage a freshly started batch stands on (decision D3). */
    public function firstStage(): ?RouteStageRow
    {
        return $this->stages[0] ?? null;
    }

    /** The stage that follows the given order-stage row (decision D4). */
    public function stageAfter(int $orderStageId): ?RouteStageRow
    {
        foreach ($this->stages as $index => $row) {
            if ($row->orderStageId === $orderStageId) {
                return $this->stages[$index + 1] ?? null;
            }
        }

        return null;
    }

    /** Stage rows in reverse — used to find the last stage holding WIP. */
    public function lastStage(): ?RouteStageRow
    {
        return $this->stages === [] ? null : $this->stages[array_key_last($this->stages)];
    }
}
