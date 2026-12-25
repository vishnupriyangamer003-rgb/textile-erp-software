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

namespace App\Support\Ui;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Godown;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockBalance;
use App\Models\Supplier;

/**
 * Live 5-step company setup checklist (PLAN Phase 15.1).
 */
class OnboardingChecklistService
{
    /**
     * @return array{
     *   completed: int,
     *   total: int,
     *   percent: int,
     *   all_done: bool,
     *   steps: list<array{
     *     number: int,
     *     key: string,
     *     title: string,
     *     description: string,
     *     done: bool,
     *     actions: list<array{label: string, route: string, permission: ?string}>
     *   }>
     * }
     */
    public function evaluate(?int $companyId): array
    {
        $step1 = $companyId !== null
            && Branch::query()->forCompany($companyId)->exists()
            && Godown::query()->forCompany($companyId)->exists();

        $step2 = $companyId !== null
            && Supplier::query()->forCompany($companyId)->exists()
            && Customer::query()->forCompany($companyId)->exists();

        $step3 = $companyId !== null
            && Product::query()->forCompany($companyId)->exists();

        $step4 = $companyId !== null
            && (StockBalance::query()->forCompany($companyId)->exists()
                || InventoryPackage::query()->forCompany($companyId)->exists());

        $step5 = $companyId !== null
            && (PurchaseOrder::query()->forCompany($companyId)->exists()
                || ProductionOrder::query()->forCompany($companyId)->exists()
                || SalesOrder::query()->forCompany($companyId)->exists());

        $steps = [
            [
                'number' => 1,
                'key' => 'company_godowns',
                'title' => 'Company & Godowns',
                'description' => 'Confirm your mill company, at least one branch, and a storage godown/rack.',
                'done' => $step1,
                'actions' => [
                    ['label' => 'Branches', 'route' => 'organisation.branches.index', 'permission' => 'organisation.view'],
                    ['label' => 'Godowns', 'route' => 'inventory.godowns.index', 'permission' => 'inventory.view'],
                ],
            ],
            [
                'number' => 2,
                'key' => 'suppliers_buyers',
                'title' => 'Suppliers & Buyers',
                'description' => 'Add at least one yarn/chemical supplier and one buyer customer.',
                'done' => $step2,
                'actions' => [
                    ['label' => 'Suppliers', 'route' => 'masters.suppliers.index', 'permission' => 'masters.view'],
                    ['label' => 'Customers', 'route' => 'masters.customers.index', 'permission' => 'masters.view'],
                ],
            ],
            [
                'number' => 3,
                'key' => 'yarns_fabrics',
                'title' => 'Yarns & Fabrics',
                'description' => 'Create your first yarn, dye, grey fabric, or finished cloth product.',
                'done' => $step3,
                'actions' => [
                    ['label' => 'Products', 'route' => 'masters.products.index', 'permission' => 'masters.view'],
                    ['label' => 'Unit catalogue', 'route' => 'units.index', 'permission' => 'units.view'],
                ],
            ],
            [
                'number' => 4,
                'key' => 'opening_stock',
                'title' => 'Opening Stock',
                'description' => 'Post opening stock in a godown or register your first roll/cone package.',
                'done' => $step4,
                'actions' => [
                    ['label' => 'Stock adjustment', 'route' => 'inventory.adjustments.create', 'permission' => 'inventory.adjust'],
                    ['label' => 'Packages', 'route' => 'packages.index', 'permission' => 'units.view'],
                ],
            ],
            [
                'number' => 5,
                'key' => 'first_order',
                'title' => 'First Order',
                'description' => 'Raise your first Purchase Order, Production Job Card, or Sales Order.',
                'done' => $step5,
                'actions' => [
                    ['label' => 'Purchase orders', 'route' => 'purchase.orders.index', 'permission' => 'purchase.view'],
                    ['label' => 'Production', 'route' => 'production.orders.index', 'permission' => 'production.view'],
                    ['label' => 'Sales orders', 'route' => 'sales.orders.index', 'permission' => 'sales.view'],
                ],
            ],
        ];

        $completed = collect($steps)->where('done', true)->count();
        $total = count($steps);

        return [
            'completed' => $completed,
            'total' => $total,
            'percent' => (int) round(($completed / $total) * 100),
            'all_done' => $completed === $total,
            'steps' => $steps,
        ];
    }
}
