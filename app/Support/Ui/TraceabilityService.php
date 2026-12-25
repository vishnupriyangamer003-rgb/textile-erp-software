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

use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\ProductionOrder;

/**
 * Bounded, eager-loaded "From Yarn to Buyer" traceability tree (PLAN Phase 15.2).
 */
class TraceabilityService
{
    /**
     * @return array{
     *   subject: array{type: string, code: string, title: string, back_url: string},
     *   stages: list<array{
     *     key: string,
     *     label: string,
     *     nodes: list<array{code: string, title: string, status: string, meta: string, url: ?string}>
     *   }>
     * }
     */
    public function tracePackage(int $companyId, InventoryPackage $package): array
    {
        $package->load(['product', 'parent', 'children']);

        $materialProductIds = [$package->product_id];

        $orders = ProductionOrder::query()
            ->forCompany($companyId)
            ->where('product_id', $package->product_id)
            ->with(['materialRequirements', 'department'])
            ->latest('id')
            ->limit(10)
            ->get();

        foreach ($orders as $mo) {
            foreach ($mo->materialRequirements as $req) {
                $materialProductIds[] = $req->product_id;
            }
        }

        $dispatches = DispatchItem::query()
            ->forCompany($companyId)
            ->where(function ($q) use ($package) {
                $q->where('inventory_package_id', $package->id)
                    ->orWhere('product_id', $package->product_id);
            })
            ->with(['dispatch.customer', 'dispatch.salesOrder'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->pluck('dispatch')
            ->filter()
            ->unique('id')
            ->values();

        return $this->assembleTree(
            $companyId,
            [
                'type' => 'Package / Roll',
                'code' => $package->package_code,
                'title' => $package->product?->name ?? 'Package',
                'back_url' => route('packages.show', $package),
            ],
            array_values(array_unique(array_filter($materialProductIds))),
            $orders,
            collect([$package])->merge($package->parent ? [$package->parent] : [])->merge($package->children),
            $dispatches,
        );
    }

    public function traceProductionOrder(int $companyId, ProductionOrder $order): array
    {
        $order->load(['product', 'materialRequirements', 'department']);

        $materialProductIds = $order->materialRequirements
            ->pluck('product_id')
            ->push($order->product_id)
            ->unique()
            ->filter()
            ->values()
            ->all();

        $packages = InventoryPackage::query()
            ->forCompany($companyId)
            ->where('product_id', $order->product_id)
            ->with('product')
            ->latest('id')
            ->limit(10)
            ->get();

        $dispatches = DispatchItem::query()
            ->forCompany($companyId)
            ->where('product_id', $order->product_id)
            ->with(['dispatch.customer', 'dispatch.salesOrder'])
            ->latest('id')
            ->limit(10)
            ->get()
            ->pluck('dispatch')
            ->filter()
            ->unique('id')
            ->values();

        return $this->assembleTree(
            $companyId,
            [
                'type' => 'Production Job Card',
                'code' => $order->order_number,
                'title' => $order->product?->name ?? 'Job card',
                'back_url' => route('production.orders.show', $order),
            ],
            $materialProductIds,
            collect([$order]),
            $packages,
            $dispatches,
        );
    }

    public function traceDispatch(int $companyId, Dispatch $dispatch): array
    {
        $dispatch->load(['customer', 'salesOrder', 'items.product']);

        $productIds = $dispatch->items->pluck('product_id')->unique()->filter()->values()->all();
        $packageIds = $dispatch->items->pluck('inventory_package_id')->unique()->filter()->values()->all();

        $orders = empty($productIds)
            ? collect()
            : ProductionOrder::query()
                ->forCompany($companyId)
                ->whereIn('product_id', $productIds)
                ->with(['materialRequirements', 'department'])
                ->latest('id')
                ->limit(10)
                ->get();

        $materialProductIds = $productIds;
        foreach ($orders as $mo) {
            foreach ($mo->materialRequirements as $req) {
                $materialProductIds[] = $req->product_id;
            }
        }

        $packages = InventoryPackage::query()
            ->forCompany($companyId)
            ->where(function ($q) use ($packageIds, $productIds) {
                if (! empty($packageIds)) {
                    $q->whereIn('id', $packageIds);
                }
                if (! empty($productIds)) {
                    $q->orWhereIn('product_id', $productIds);
                }
            })
            ->with('product')
            ->latest('id')
            ->limit(10)
            ->get();

        return $this->assembleTree(
            $companyId,
            [
                'type' => 'Customer Dispatch',
                'code' => $dispatch->dispatch_number,
                'title' => $dispatch->customer?->name ?? 'Buyer dispatch',
                'back_url' => route('sales.dispatches.show', $dispatch),
            ],
            array_values(array_unique(array_filter($materialProductIds))),
            $orders,
            $packages,
            collect([$dispatch]),
        );
    }

    private function assembleTree(
        int $companyId,
        array $subject,
        array $productIds,
        $orders,
        $packages,
        $dispatches,
    ): array {
        $grnItems = empty($productIds)
            ? collect()
            : GoodsReceiptItem::query()
                ->forCompany($companyId)
                ->whereIn('product_id', $productIds)
                ->with(['goodsReceipt.purchaseOrder.supplier', 'goodsReceipt.supplier', 'product'])
                ->latest('id')
                ->limit(12)
                ->get();

        $grns = $grnItems->pluck('goodsReceipt')->filter()->unique('id')->values();
        $pos = $grns->pluck('purchaseOrder')->filter()->unique('id')->values();

        $grnIds = $grns->pluck('id')->all();
        $inspections = empty($grnIds)
            ? collect()
            : Inspection::query()
                ->forCompany($companyId)
                ->whereIn('goods_receipt_id', $grnIds)
                ->with('standard')
                ->latest('id')
                ->limit(12)
                ->get();

        return [
            'subject' => $subject,
            'stages' => [
                [
                    'key' => 'po',
                    'label' => '1. Supplier PO',
                    'nodes' => $pos->map(fn ($po) => [
                        'code' => $po->po_number,
                        'title' => $po->supplier?->name ?? 'Supplier',
                        'status' => ucfirst(str_replace('_', ' ', $po->status)),
                        'meta' => 'Order date '.($po->order_date?->format('Y-m-d') ?? '—'),
                        'url' => route('purchase.orders.show', $po),
                    ])->values()->all(),
                ],
                [
                    'key' => 'grn',
                    'label' => '2. Goods Receipt (GRN)',
                    'nodes' => $grns->map(fn ($grn) => [
                        'code' => $grn->grn_number,
                        'title' => $grn->supplier?->name ?? 'Gate receipt',
                        'status' => ucfirst($grn->status),
                        'meta' => 'Received '.($grn->receipt_date?->format('Y-m-d') ?? '—'),
                        'url' => route('purchase.grns.show', $grn),
                    ])->values()->all(),
                ],
                [
                    'key' => 'qc',
                    'label' => '3. QA Inspection',
                    'nodes' => $inspections->map(fn ($ins) => [
                        'code' => $ins->inspection_number,
                        'title' => $ins->standard?->name ?? 'Quality check',
                        'status' => ucfirst($ins->status),
                        'meta' => ucfirst($ins->verdict ?? 'pending'),
                        'url' => route('quality.inspections.show', $ins),
                    ])->values()->all(),
                ],
                [
                    'key' => 'mo',
                    'label' => '4. Dye / Weave Job Card',
                    'nodes' => $orders->map(fn ($mo) => [
                        'code' => $mo->order_number,
                        'title' => $mo->department?->name ?? 'Production',
                        'status' => ucfirst(str_replace('_', ' ', $mo->status)),
                        'meta' => 'Planned '.rtrim(rtrim(number_format((float) $mo->planned_quantity, 6, '.', ''), '0'), '.'),
                        'url' => route('production.orders.show', $mo),
                    ])->values()->all(),
                ],
                [
                    'key' => 'pkg',
                    'label' => '5. Finished Roll / Package',
                    'nodes' => $packages->unique('id')->map(fn ($pkg) => [
                        'code' => $pkg->package_code,
                        'title' => $pkg->product?->name ?? 'Roll / Cone',
                        'status' => ucfirst($pkg->status),
                        'meta' => 'Avail '.rtrim(rtrim(number_format((float) $pkg->available_quantity, 6, '.', ''), '0'), '.'),
                        'url' => route('packages.show', $pkg),
                    ])->values()->all(),
                ],
                [
                    'key' => 'dispatch',
                    'label' => '6. Customer Dispatch',
                    'nodes' => $dispatches->map(fn ($dsp) => [
                        'code' => $dsp->dispatch_number,
                        'title' => $dsp->customer?->name ?? 'Buyer',
                        'status' => ucfirst($dsp->status),
                        'meta' => $dsp->salesOrder ? 'SO '.$dsp->salesOrder->so_number : 'Direct dispatch',
                        'url' => route('sales.dispatches.show', $dsp),
                    ])->values()->all(),
                ],
            ],
        ];
    }
}
