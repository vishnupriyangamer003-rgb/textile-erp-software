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

/*
|--------------------------------------------------------------------------
| Sidebar navigation (single source of truth)
|--------------------------------------------------------------------------
| Every module link is permission-gated: an item is only rendered when the
| authenticated user passes Gate::allows($permission). Items without a route
| are shown as disabled placeholders so operators can see the roadmap
| (PLAN.md §3 module map) without clicking into a 404.
|
| 'accent' maps to tailwind.config.js -> theme.extend.colors.module
*/

return [
    [
        'label' => 'Overview',
        'items' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'grid', 'permission' => null],
            ['label' => 'Shop floor', 'route' => 'floor.index', 'active' => 'floor.*', 'icon' => 'layers', 'permission' => null],
            ['label' => 'Setup wizard', 'route' => 'onboarding.index', 'active' => 'onboarding.*', 'icon' => 'check', 'permission' => null, 'exclude_roles' => ['operator']],
            ['label' => 'Role handbooks', 'route' => 'handbooks.index', 'active' => 'handbooks.*', 'icon' => 'receipt', 'permission' => null],
            ['label' => 'Approvals queue', 'route' => 'approvals.index', 'active' => 'approvals.*', 'icon' => 'check', 'permission' => 'approvals.approve', 'accent' => 'purchase'],
        ],
    ],
    [
        'label' => 'Setup',
        'items' => [
            ['label' => 'Organisation', 'route' => 'organisation.companies.index', 'active' => 'organisation.*', 'icon' => 'building', 'permission' => 'organisation.view', 'accent' => 'purchase', 'exclude_roles' => ['operator']],
            ['label' => 'Masters', 'route' => 'masters.products.index', 'active' => 'masters.*', 'icon' => 'tag', 'permission' => 'masters.view', 'accent' => 'inventory'],
            ['label' => 'Unit catalogue', 'route' => 'units.index', 'active' => 'units.*', 'icon' => 'ruler', 'permission' => 'units.view', 'accent' => 'inventory'],
            ['label' => 'Packages', 'route' => 'packages.index', 'active' => 'packages.*', 'icon' => 'box', 'permission' => 'units.view', 'accent' => 'inventory'],
            ['label' => 'Bulk Import / Export', 'route' => 'data-transfer.index', 'active' => 'data-transfer.*', 'icon' => 'upload', 'permission' => 'masters.view', 'accent' => 'inventory', 'exclude_roles' => ['operator']],
        ],
    ],
    [
        'label' => 'Operations',
        'items' => [
            ['label' => 'Inventory', 'route' => 'inventory.godowns.index', 'active' => 'inventory.godowns.*', 'icon' => 'box', 'permission' => 'inventory.view', 'accent' => 'inventory'],
            ['label' => 'Stock enquiry', 'route' => 'inventory.stock.index', 'active' => 'inventory.stock.*', 'icon' => 'box', 'permission' => 'inventory.view', 'accent' => 'inventory'],
            ['label' => 'Stock adjustments', 'route' => 'inventory.adjustments.create', 'active' => 'inventory.adjustments.*', 'icon' => 'sliders', 'permission' => 'inventory.adjust', 'accent' => 'inventory'],
            ['label' => 'Reservations', 'route' => 'inventory.reservations.index', 'active' => 'inventory.reservations.*', 'icon' => 'receipt', 'permission' => 'inventory.view', 'accent' => 'inventory'],
            ['label' => 'Purchases & Receipts', 'route' => 'purchase.orders.index', 'active' => 'purchase.*', 'icon' => 'cart', 'permission' => 'purchase.view', 'accent' => 'purchase'],
            ['label' => 'Quality', 'route' => 'quality.inspections.index', 'active' => 'quality.*', 'icon' => 'shield', 'permission' => 'quality.view', 'accent' => 'quality'],
            ['label' => 'Formulas', 'route' => 'formulas.index', 'active' => 'formulas.*', 'icon' => 'function', 'permission' => 'formulas.view', 'accent' => 'formula'],
            ['label' => 'Bill of materials', 'route' => 'bom.index', 'active' => 'bom.*', 'icon' => 'box', 'permission' => 'bom.view', 'accent' => 'formula'],
            ['label' => 'Sales', 'route' => 'sales.orders.index', 'active' => 'sales.orders.*', 'icon' => 'receipt', 'permission' => 'sales.view', 'accent' => 'sales'],
            ['label' => 'Dispatches', 'route' => 'sales.dispatches.index', 'active' => 'sales.dispatches.*', 'icon' => 'box', 'permission' => 'sales.view', 'accent' => 'sales'],
            ['label' => 'Production', 'route' => 'production.orders.index', 'active' => 'production.*', 'icon' => 'cog', 'permission' => 'production.view', 'accent' => 'production'],
            ['label' => 'Floor Progress & Routes', 'route' => 'wip.board.index', 'active' => 'wip.board.*|wip.orders.*', 'icon' => 'route', 'permission' => 'wip.view', 'accent' => 'wip'],
            ['label' => 'Routes', 'route' => 'wip.routes.index', 'active' => 'wip.routes.*', 'icon' => 'route', 'permission' => 'wip.view', 'accent' => 'wip'],
        ],
    ],
    [
        'label' => 'Insight & control',
        'items' => [
            ['label' => 'Reports', 'route' => 'reports.index', 'active' => 'reports.*', 'icon' => 'chart', 'permission' => 'reports.view', 'accent' => 'sales'],
            ['label' => 'Audit log', 'route' => 'audit.index', 'active' => 'audit.*', 'icon' => 'history', 'permission' => 'audit.view', 'accent' => 'purchase', 'exclude_roles' => ['operator']],
        ],
    ],
    [
        'label' => 'Administration',
        'items' => [
            ['label' => 'Profile', 'route' => 'profile.edit', 'icon' => 'user', 'permission' => null],
            ['label' => 'Staff', 'route' => 'staff.index', 'active' => 'staff.index|staff.create|staff.edit|staff.show', 'icon' => 'user', 'permission' => 'staff.view', 'accent' => 'purchase', 'exclude_roles' => ['operator']],
            ['label' => 'Employee Salaries', 'route' => 'staff.salaries.index', 'active' => 'staff.salaries.*', 'icon' => 'check', 'permission' => 'staff.view', 'accent' => 'purchase', 'exclude_roles' => ['operator']],
            ['label' => 'GST Invoices', 'route' => 'finance.invoices.index', 'active' => 'finance.invoices.*', 'icon' => 'document', 'permission' => 'finance.view', 'accent' => 'sales', 'exclude_roles' => ['operator']],
            ['label' => 'Party Ledgers', 'route' => 'finance.ledgers.index', 'active' => 'finance.ledgers.*', 'icon' => 'currency', 'permission' => 'finance.view', 'accent' => 'sales', 'exclude_roles' => ['operator']],
            ['label' => 'Batch Costing', 'route' => 'finance.costing.index', 'active' => 'finance.costing.*', 'icon' => 'chart', 'permission' => 'finance.view', 'accent' => 'production', 'exclude_roles' => ['operator']],
            ['label' => 'Roles & permissions', 'route' => 'settings.roles', 'active' => 'settings.*', 'icon' => 'key', 'permission' => 'settings.view', 'accent' => 'purchase', 'exclude_roles' => ['operator']],
            ['label' => 'Trash & restore', 'route' => 'trash.index', 'active' => 'trash.*', 'icon' => 'history', 'permission' => 'settings.view', 'accent' => 'purchase', 'exclude_roles' => ['operator']],
        ],
    ],
];
