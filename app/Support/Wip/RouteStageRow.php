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
 * One stage of the resolved route as the ORDER holds it (PLAN Phase 10).
 *
 * Deliberately built from `production_order_stages` rows, not from the
 * route's configuration rows: those are the rows WIP is booked against and
 * the ones that survive a later route edit untouched (decision D6).
 */
final readonly class RouteStageRow
{
    public function __construct(
        public int $orderStageId,
        /** Config stage id — NULL for the default "Production" snapshot row (D3). */
        public ?int $stageId,
        /** The route row this stage was copied from, when the order is route-bound. */
        public ?int $routeStageId,
        public string $name,
        public int $sortOrder,
        public ?int $departmentId,
        public string $status,
        public bool $allowsPartial,
        public bool $allowsRework,
    ) {}
}
