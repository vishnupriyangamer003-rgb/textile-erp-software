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

use App\Models\Company;
use App\Models\SuperAdmin\XUiTheme;
use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminStudioResolver;
use App\Support\SuperAdmin\SuperAdminUiThemeResolver;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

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

if (! function_exists('erp_theme_company_id')) {
    /**
     * Phase 29 — the company whose presentation bundle applies to this
     * request. Normally the active company; outside any company scope
     * (sign-in screen, console) it falls back to the ONLY company when the
     * install has exactly one, so a single-tenant mill's login page is
     * branded. Multi-company installs stay neutral (null = defaults).
     */
    function erp_theme_company_id(): ?int
    {
        $companyId = app(CurrentCompany::class)->id();
        if ($companyId !== null) {
            return $companyId;
        }

        $ids = Company::query()->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}

if (! function_exists('erp_theme')) {
    /**
     * Phase 29 — resolved presentation bundle (x_ui_themes) for this
     * request: preset, density, light/dark default, branded sign-in
     * copy/images, locale and date/number formats. Safe defaults when the
     * company has no theme row, so unthemed installs render exactly as
     * before. PRESENTATION ONLY — never a source of truth for stored values.
     *
     * @return array<string, mixed>
     */
    function erp_theme(): array
    {
        return app(SuperAdminUiThemeResolver::class)
            ->forCompany(erp_theme_company_id());
    }
}

if (! function_exists('erp_brand_primary')) {
    /**
     * Effective primary colour: tenant branding override → theme preset →
     * the original indigo. Used by the layouts, the sign-in screen and the
     * Studio live preview so every surface agrees on one value.
     */
    function erp_brand_primary(?int $companyId = null): string
    {
        $companyId ??= erp_theme_company_id();
        $theme = app(SuperAdminUiThemeResolver::class)->forCompany($companyId);
        $colorMode = $theme['color_mode'] ?? 'preset';

        if ($colorMode === 'single' && ! empty($theme['custom_primary_color'])) {
            return (string) $theme['custom_primary_color'];
        }
        if ($colorMode === 'gradient' && ! empty($theme['gradient_from'])) {
            return (string) $theme['gradient_from'];
        }

        $branding = app(SuperAdminStudioResolver::class)->forCompany($companyId)['branding'] ?? [];
        $presetKey = $theme['theme_preset'] ?? 'default';
        $preset = config("superadmin.ui_theme_presets.{$presetKey}") ?: config('superadmin.ui_theme_presets.default');

        return $branding['primary_color'] ?? $preset['primary'] ?? '#4f46e5';
    }
}

if (! function_exists('erp_brand_accent')) {
    /**
     * Effective accent colour (same precedence chain as erp_brand_primary).
     */
    function erp_brand_accent(?int $companyId = null): string
    {
        $companyId ??= erp_theme_company_id();
        $theme = app(SuperAdminUiThemeResolver::class)->forCompany($companyId);
        $colorMode = $theme['color_mode'] ?? 'preset';

        if ($colorMode === 'single' && ! empty($theme['custom_accent_color'])) {
            return (string) $theme['custom_accent_color'];
        }
        if ($colorMode === 'gradient' && ! empty($theme['gradient_to'])) {
            return (string) $theme['gradient_to'];
        }

        $branding = app(SuperAdminStudioResolver::class)->forCompany($companyId)['branding'] ?? [];
        $presetKey = $theme['theme_preset'] ?? 'default';
        $preset = config("superadmin.ui_theme_presets.{$presetKey}") ?: config('superadmin.ui_theme_presets.default');

        return $branding['accent_color'] ?? $preset['accent'] ?? '#0d9488';
    }
}

if (! function_exists('erp_brand_gradient')) {
    /**
     * Effective CSS linear-gradient when color_mode === 'gradient', or null.
     */
    function erp_brand_gradient(?int $companyId = null): ?string
    {
        $companyId ??= erp_theme_company_id();
        $theme = app(SuperAdminUiThemeResolver::class)->forCompany($companyId);
        if (($theme['color_mode'] ?? 'preset') !== 'gradient') {
            return null;
        }

        $from = ! empty($theme['gradient_from']) ? (string) $theme['gradient_from'] : erp_brand_primary($companyId);
        $to = ! empty($theme['gradient_to']) ? (string) $theme['gradient_to'] : erp_brand_accent($companyId);
        $angle = in_array($theme['gradient_angle'] ?? '135deg', XUiTheme::GRADIENT_ANGLES, true)
            ? (string) $theme['gradient_angle']
            : '135deg';

        return "linear-gradient({$angle}, {$from}, {$to})";
    }
}

if (! function_exists('erp_date')) {
    /**
     * Phase 29 — render-time date formatting through the company's
     * `date_format` (or an explicit $format). Presentation only: stored
     * values are never rewritten. Unparseable input is echoed verbatim
     * rather than crashing a screen.
     */
    function erp_date(mixed $value, ?string $format = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $format ??= (string) (erp_theme()['date_format'] ?? 'd M Y');

        try {
            $date = $value instanceof DateTimeInterface
                ? Carbon::createFromInterface($value)
                : Carbon::parse($value);
        } catch (Throwable) {
            return (string) $value;
        }

        return $date->format($format);
    }
}

if (! function_exists('erp_number')) {
    /**
     * Phase 29 — render-time number formatting through the company's
     * `number_format` (or an explicit $format). PRESENTATION ONLY: the
     * quantity-only invariant is untouched — this never writes back, never
     * rounds a stored value, and non-numeric input passes through as-is.
     */
    function erp_number(mixed $value, ?int $decimals = null, ?string $format = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (! is_numeric($value)) {
            return (string) $value;
        }

        $format ??= (string) (erp_theme()['number_format'] ?? '1,234.56');

        [$thousands, $decimal] = match ($format) {
            '1.234,56' => ['.', ','],
            '1 234,56' => [' ', ','],
            default => [',', '.'],
        };

        return number_format((float) $value, $decimals ?? 2, $decimal, $thousands);
    }
}

if (! function_exists('erp_branding_image_url')) {
    /**
     * Phase 29 — public URL for a stored branding image (sign-in logo or
     * background), or null when the path is empty or is NOT a
     * server-generated `branding/{companyId}/…` image path. Hostile
     * `javascript:` / `data:` / absolute URLs are refused by
     * `sanitizeAssetPath()`, so nothing user-controlled can ever be echoed
     * into `src` / `href` / `url()` (§6.6).
     */
    function erp_branding_image_url(?string $path): ?string
    {
        try {
            $clean = app(SuperAdminUiThemeResolver::class)->sanitizeAssetPath($path);
        } catch (SuperAdminException) {
            return null;
        }

        if ($clean === null) {
            return null;
        }

        return Storage::disk('public')->url($clean);
    }
}
