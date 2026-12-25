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

namespace App\Support\SuperAdmin;

use App\Models\SuperAdmin\XUiTheme;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Cache-backed resolver for the per-company Phase 29 presentation bundle
 * (`x_ui_themes`): theme preset, density, light/dark default, branded
 * sign-in copy/images, locale and date/number formats.
 *
 * Same §6.1 pattern as the Studio/Control resolvers: a 10-minute cache plus
 * a per-request memory, safe defaults when no row (or no company) exists,
 * and `forget()` called by the service after every write. With no theme row
 * the layouts emit NO extra markup, so an unthemed company renders exactly
 * as before Phase 29.
 */
class SuperAdminUiThemeResolver
{
    /** @var array<int, array<string, mixed>> */
    private array $memory = [];

    /**
     * @return array<string, mixed>
     */
    public function forCompany(?int $companyId): array
    {
        $defaults = $this->defaults();

        if ($companyId === null || $companyId <= 0) {
            return $defaults;
        }

        if (isset($this->memory[$companyId])) {
            return $this->memory[$companyId];
        }

        $resolved = Cache::remember($this->cacheKey($companyId), now()->addMinutes(10), function () use ($companyId, $defaults): array {
            $connection = config('superadmin.connection');
            if (! Schema::connection($connection)->hasTable('x_ui_themes')) {
                return $defaults;
            }

            $theme = XUiTheme::query()->where('company_id', $companyId)->first();
            if ($theme === null) {
                return $defaults;
            }

            return [
                'exists' => true,
                'theme_preset' => $theme->theme_preset,
                'design_style' => $theme->design_style ?: 'default',
                'color_mode' => $theme->color_mode ?: 'preset',
                'custom_primary_color' => $theme->custom_primary_color,
                'custom_accent_color' => $theme->custom_accent_color,
                'gradient_from' => $theme->gradient_from,
                'gradient_to' => $theme->gradient_to,
                'gradient_angle' => $theme->gradient_angle ?: '135deg',
                'density' => $theme->density,
                'default_theme' => $theme->default_theme,
                'sidebar_collapsed_default' => (bool) $theme->sidebar_collapsed_default,
                'login_headline' => $theme->login_headline,
                'login_subtext' => $theme->login_subtext,
                'login_background_path' => $theme->login_background_path,
                'login_logo_path' => $theme->login_logo_path,
                'locale' => $theme->locale,
                'date_format' => $theme->date_format,
                'number_format' => $theme->number_format,
            ];
        });

        return $this->memory[$companyId] = $resolved;
    }

    /**
     * Safe defaults — identical to a fresh row, used when the company has
     * no theme row (or the table does not exist yet).
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'exists' => false,
            'theme_preset' => 'default',
            'design_style' => 'default',
            'color_mode' => 'preset',
            'custom_primary_color' => null,
            'custom_accent_color' => null,
            'gradient_from' => null,
            'gradient_to' => null,
            'gradient_angle' => '135deg',
            'density' => 'comfortable',
            'default_theme' => 'light',
            'sidebar_collapsed_default' => false,
            'login_headline' => null,
            'login_subtext' => null,
            'login_background_path' => null,
            'login_logo_path' => null,
            'locale' => 'en',
            'date_format' => 'd M Y',
            'number_format' => '1,234.56',
        ];
    }

    /**
     * Validate a stored branding asset path (logo/background): it must be a
     * server-generated RELATIVE `branding/{companyId}/name.ext` path, so a
     * hostile `javascript:` / `data:` / protocol-relative URL that somehow
     * reached the column can never be echoed into `href`/`src`.
     *
     * @throws SuperAdminException
     */
    public function sanitizeAssetPath(?string $path, ?int $companyId = null): ?string
    {
        $trimmed = trim((string) ($path ?? ''));
        if ($trimmed === '') {
            return null;
        }

        if (! preg_match('#^branding/\d+/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp)$#', $trimmed)) {
            throw new SuperAdminException('Branding image must be a stored image path under branding/{companyId}/ (JPG, PNG or WebP).');
        }

        if ($companyId !== null && (int) explode('/', $trimmed)[1] !== (int) $companyId) {
            throw new SuperAdminException('Branding image belongs to a different company.');
        }

        return $trimmed;
    }

    public function forget(?int $companyId): void
    {
        if ($companyId === null) {
            return;
        }

        unset($this->memory[$companyId]);
        Cache::forget($this->cacheKey($companyId));
    }

    private function cacheKey(int $companyId): string
    {
        return "superadmin.uitheme.company.{$companyId}";
    }
}
