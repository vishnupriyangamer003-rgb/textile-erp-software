<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super-Admin Control-Plane Connection
    |--------------------------------------------------------------------------
    | Defaults to null (uses the default `textilerp` / SQLite connection) so
    | x_* tables share ACID transactions, real FKs to `companies`, and single-DB
    | backups. Set SUPERADMIN_DB_CONNECTION later if separating to a SaaS DB.
    */
    'connection' => env('SUPERADMIN_DB_CONNECTION'),

    /*
    |--------------------------------------------------------------------------
    | Supported Business Modes
    |--------------------------------------------------------------------------
    */
    'business_modes' => [
        'standard_mill' => 'Standard Textile Mill',
        'b2b_wholesale' => 'B2B Wholesale & Bulk Mill',
        'job_work' => 'Job-Work / Commission Processing',
    ],

    /*
    |--------------------------------------------------------------------------
    | Operational Statuses
    |--------------------------------------------------------------------------
    */
    'operational_statuses' => [
        'active' => 'Active (Normal)',
        'read_only_freeze' => 'Read-Only Freeze',
        'suspended' => 'Suspended (Blocked)',
    ],

    /*
    |--------------------------------------------------------------------------
    | Modules Controlled by x_module_toggles
    |--------------------------------------------------------------------------
    */
    'toggleable_modules' => [
        'purchase' => 'Purchase & GRN',
        'quality' => 'Quality & Holds',
        'formulas' => 'Formula Engine',
        'bom' => 'Bill of Materials',
        'production' => 'Manufacturing',
        'sales' => 'Sales & Dispatches',
        'wip' => 'WIP & Routes',
        'reports' => 'Reports & Exports',
    ],

    /*
    |--------------------------------------------------------------------------
    | Phase 29 — UI Theme Presets (x_ui_themes.theme_preset)
    |--------------------------------------------------------------------------
    | Each preset is a CSS-variable pack: primary/accent hex + UI font,
    | emitted as `--brand-primary` / `--brand-accent` / `--font-ui` so one
    | `npm run build` serves every theme (Tailwind tokens stay authoritative,
    | PLAN §11.6 — presets only remap variables, never fork the design system).
    */
    'ui_theme_presets' => [
        'default' => [
            'label' => 'Default Indigo',
            'primary' => '#4f46e5',
            'accent' => '#0d9488',
            'font' => "'Inter', ui-sans-serif, system-ui, sans-serif",
        ],
        'soft' => [
            'label' => 'Soft Violet',
            'primary' => '#7c3aed',
            'accent' => '#0891b2',
            'font' => "'Inter', ui-sans-serif, system-ui, sans-serif",
        ],
        'contrast' => [
            'label' => 'High Contrast Blue',
            'primary' => '#1d4ed8',
            'accent' => '#b45309',
            'font' => "'Inter', ui-sans-serif, system-ui, sans-serif",
        ],
        'compact_dense' => [
            'label' => 'Slate Compact',
            'primary' => '#334155',
            'accent' => '#0f766e',
            'font' => "'Inter', ui-sans-serif, system-ui, sans-serif",
        ],
    ],

];
