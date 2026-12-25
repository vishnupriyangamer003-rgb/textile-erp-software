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

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 29.1 — one row per company with the presentation bundle
 * (theme preset, density, light/dark default, branded sign-in copy/images,
 * locale, date & number formats). Presentation only: never a source of
 * truth for stored values or quantity math.
 */
class XUiTheme extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    /** CSS-variable preset packs (config/superadmin.php `ui_theme_presets`). */
    public const PRESETS = ['default', 'soft', 'contrast', 'compact_dense'];

    /** Full UI surface & component design styles (Phase 32). */
    public const DESIGN_STYLES = ['default', 'flat', 'claymorphism', 'soft_ui', 'dimensional'];

    /** Root color modes controlled by Super-Admin (Phase 32.6). */
    public const COLOR_MODES = ['preset', 'single', 'gradient'];

    /** Allowed CSS linear-gradient angles. */
    public const GRADIENT_ANGLES = ['45deg', '90deg', '135deg', '180deg'];

    /** Row spacing modes consumed by the `.erp-table` density rules. */
    public const DENSITIES = ['comfortable', 'compact'];

    /** Server-side light/dark default; the user's own toggle still wins. */
    public const DEFAULT_THEMES = ['light', 'dark', 'system'];

    /** Render-time separators only — stored quantities are never re-formatted. */
    public const NUMBER_FORMATS = ['1,234.56', '1.234,56', '1 234,56'];

    /** Render-time formats for `erp_date()`. */
    public const DATE_FORMATS = ['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y', 'd M Y H:i'];

    /** html lang values for the branded shell. */
    public const LOCALES = ['en', 'hi', 'gu', 'ta'];

    protected $table = 'x_ui_themes';

    protected $fillable = [
        'company_id',
        'theme_preset',
        'design_style',
        'color_mode',
        'custom_primary_color',
        'custom_accent_color',
        'gradient_from',
        'gradient_to',
        'gradient_angle',
        'density',
        'default_theme',
        'sidebar_collapsed_default',
        'login_headline',
        'login_subtext',
        'login_background_path',
        'login_logo_path',
        'locale',
        'date_format',
        'number_format',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'sidebar_collapsed_default' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
