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

];
