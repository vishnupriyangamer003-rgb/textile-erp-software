<?php

use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminControlResolver;

if (! function_exists('crudEnabled')) {
    /**
     * Phase 23 — display/report-only mode for the ACTIVE company.
     *
     * True (the default for every company) means Create/Edit/Delete are
     * available. False means Super-Admin switched the company to
     * display-only: mutation buttons/forms must not render and every
     * non-GET write is refused by EnforceTenantControls, while viewing,
     * reports, printing and CSV/PDF export keep working.
     *
     * Returns true outside a company scope (console, seeders, tests with
     * no company) so nothing is hidden by accident.
     */
    function crudEnabled(): bool
    {
        return app(SuperAdminControlResolver::class)
            ->isCrudAllowed(app(CurrentCompany::class)->id());
    }
}
