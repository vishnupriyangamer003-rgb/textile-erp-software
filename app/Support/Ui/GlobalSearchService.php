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

use App\Models\GoodsReceipt;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\User;

/**
 * Permission-aware, company-scoped universal command search (PLAN Phase 14).
 */
class GlobalSearchService
{
    /**
     * @return list<array{type: string, code: string, title: string, subtitle: string, url: string}>
     */
    public function search(int $companyId, User $user, string $query, int $limit = 15): array
    {
        $term = trim($query);

        if ($term === '') {
            return [];
        }

        $results = [];
        $like = "%{$term}%";

        if ($user->can('masters.view')) {
            foreach (Product::query()
                ->forCompany($companyId)
                ->where(fn ($q) => $q->where('code', 'like', $like)->orWhere('name', 'like', $like))
                ->limit(4)
                ->get() as $product) {
                $results[] = [
                    'type' => 'Product',
                    'code' => $product->code,
                    'title' => $product->name,
                    'subtitle' => 'Master product',
                    'url' => route('masters.products.edit', $product),
                ];
            }

            foreach (ProductVariant::query()
                ->forCompany($companyId)
                ->where(fn ($q) => $q->where('sku', 'like', $like)->orWhere('barcode', 'like', $like))
                ->with('product')
                ->limit(3)
                ->get() as $variant) {
                $results[] = [
                    'type' => 'Variant',
                    'code' => $variant->sku,
                    'title' => $variant->name,
                    'subtitle' => $variant->product?->name ?? 'Product variant',
                    'url' => route('masters.products.edit', $variant->product_id),
                ];
            }
        }

        if ($user->can('units.view')) {
            foreach (InventoryPackage::query()
                ->forCompany($companyId)
                ->where('package_code', 'like', $like)
                ->with('product')
                ->limit(4)
                ->get() as $pkg) {
                $results[] = [
                    'type' => 'Package / Roll',
                    'code' => $pkg->package_code,
                    'title' => $pkg->product?->name ?? 'Package',
                    'subtitle' => ucfirst($pkg->status),
                    'url' => route('packages.show', $pkg),
                ];
            }
        }

        if ($user->can('purchase.view')) {
            foreach (PurchaseOrder::query()
                ->forCompany($companyId)
                ->where('po_number', 'like', $like)
                ->with('supplier')
                ->limit(3)
                ->get() as $po) {
                $results[] = [
                    'type' => 'Purchase Order',
                    'code' => $po->po_number,
                    'title' => $po->supplier?->name ?? 'Supplier PO',
                    'subtitle' => ucfirst(str_replace('_', ' ', $po->status)),
                    'url' => route('purchase.orders.show', $po),
                ];
            }

            foreach (GoodsReceipt::query()
                ->forCompany($companyId)
                ->where('grn_number', 'like', $like)
                ->with('supplier')
                ->limit(3)
                ->get() as $grn) {
                $results[] = [
                    'type' => 'Goods Receipt',
                    'code' => $grn->grn_number,
                    'title' => $grn->supplier?->name ?? 'GRN',
                    'subtitle' => ucfirst($grn->status),
                    'url' => route('purchase.grns.show', $grn),
                ];
            }
        }

        if ($user->can('quality.view')) {
            foreach (Inspection::query()
                ->forCompany($companyId)
                ->where(fn ($q) => $q->where('inspection_number', 'like', $like)->orWhere('lot_reference', 'like', $like))
                ->limit(3)
                ->get() as $ins) {
                $results[] = [
                    'type' => 'Quality Inspection',
                    'code' => $ins->inspection_number,
                    'title' => $ins->lot_reference ?? 'Inspection',
                    'subtitle' => ucfirst($ins->result ?? $ins->status),
                    'url' => route('quality.inspections.show', $ins),
                ];
            }
        }

        if ($user->can('production.view')) {
            foreach (ProductionOrder::query()
                ->forCompany($companyId)
                ->where('order_number', 'like', $like)
                ->with('product')
                ->limit(3)
                ->get() as $mo) {
                $results[] = [
                    'type' => 'Production Order',
                    'code' => $mo->order_number,
                    'title' => $mo->product?->name ?? 'Manufacturing',
                    'subtitle' => ucfirst(str_replace('_', ' ', $mo->status)),
                    'url' => route('production.orders.show', $mo),
                ];
            }
        }

        if ($user->can('sales.view')) {
            foreach (SalesOrder::query()
                ->forCompany($companyId)
                ->where(fn ($q) => $q->where('so_number', 'like', $like)->orWhere('customer_po_no', 'like', $like))
                ->with('customer')
                ->limit(3)
                ->get() as $so) {
                $results[] = [
                    'type' => 'Sales Order',
                    'code' => $so->so_number,
                    'title' => $so->customer?->name ?? 'Customer SO',
                    'subtitle' => ucfirst(str_replace('_', ' ', $so->status)),
                    'url' => route('sales.orders.show', $so),
                ];
            }
        }

        return array_slice($results, 0, $limit);
    }
}
