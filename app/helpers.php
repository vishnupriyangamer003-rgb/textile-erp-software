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

if (! function_exists('impersonating')) {
    /**
     * Phase 27.2 — is the current request being made by a Super-Admin who is
     * visiting a company login ("Login As")?
     *
     * Read straight off the session so it works from anywhere (middleware,
     * views, the audit logger) without needing the request to be passed in.
     * Returns false outside a request or with no session (console, CLI, unit
     * tests), so callers never have to guard for it themselves.
     */
    function impersonating(): bool
    {
        return impersonationContext() !== null;
    }
}

if (! function_exists('impersonationContext')) {
    /**
     * The active "Login As" snapshot stored in the session by
     * `ImpersonationService::start()` (or null when nobody is impersonating):
     * row_id, actor_id/name, target id/name/email/role, company id/name.
     *
     * @return array<string, mixed>|null
     */
    function impersonationContext(): ?array
    {
        $request = request();

        if (! $request->hasSession()) {
            return null;
        }

        $context = $request->session()->get('erp_impersonation');

        return is_array($context) ? $context : null;
    }
}
