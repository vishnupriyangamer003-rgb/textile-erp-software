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

namespace App\Http\Controllers\Ui;

use App\Http\Controllers\Controller;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\ProductionOrder;
use App\Models\PurchaseOrder;
use App\Models\QualityDisposition;
use App\Models\SalesOrder;
use App\Models\StockBalance;
use App\Support\CurrentCompany;
use App\Support\SuperAdmin\SuperAdminDocumentTemplateResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FloorConsoleController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $filter = $request->string('filter')->trim()->toString() ?: 'open_orders';

        $openOrders = collect();
        $lowStock = collect();
        $qaHolds = collect();

        if ($companyId !== null) {
            if ($filter === 'open_orders') {
                $openOrders = ProductionOrder::query()
                    ->forCompany($companyId)
                    ->whereIn('status', [ProductionOrder::STATUS_DRAFT, ProductionOrder::STATUS_IN_PROGRESS])
                    ->with(['product', 'stockUnit'])
                    ->latest('id')
                    ->limit(15)
                    ->get();
            } elseif ($filter === 'low_stock') {
                $lowStock = StockBalance::query()
                    ->forCompany($companyId)
                    ->whereRaw('(quantity - reserved) <= 10')
                    ->with(['product', 'godown', 'location'])
                    ->orderByRaw('(quantity - reserved) asc')
                    ->limit(15)
                    ->get();
            } elseif ($filter === 'qa_hold') {
                $disposed = QualityDisposition::query()
                    ->forCompany($companyId)
                    ->select('goods_receipt_item_id', DB::raw('SUM(quantity) as total'))
                    ->groupBy('goods_receipt_item_id')
                    ->pluck('total', 'goods_receipt_item_id');

                $qaHolds = GoodsReceiptItem::query()
                    ->forCompany($companyId)
                    ->where('held_quantity', '>', 0)
                    ->with(['goodsReceipt', 'product', 'unit'])
                    ->latest('id')
                    ->limit(25)
                    ->get()
                    ->filter(fn ($line) => (float) $line->held_quantity - (float) ($disposed[$line->id] ?? 0) > 0)
                    ->values();
            }
        }

        return view('floor.index', [
            'filter' => $filter,
            'openOrders' => $openOrders,
            'lowStock' => $lowStock,
            'qaHolds' => $qaHolds,
        ]);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $companyId = $this->scope()->id();
        $code = strtoupper($request->string('code')->trim()->toString());

        if ($companyId === null || $code === '') {
            return back()->with('error', 'Enter or scan a package, order, or receipt code.');
        }

        $user = $request->user();

        if ($user->can('units.view')) {
            $pkg = InventoryPackage::query()
                ->forCompany($companyId)
                ->whereRaw('UPPER(package_code) = ?', [$code])
                ->first();
            if ($pkg !== null) {
                return redirect()->route('packages.show', $pkg);
            }
        }

        if ($user->can('production.view')) {
            $mo = ProductionOrder::query()
                ->forCompany($companyId)
                ->whereRaw('UPPER(order_number) = ?', [$code])
                ->first();
            if ($mo !== null) {
                return redirect()->route('production.orders.show', $mo);
            }
        }

        if ($user->can('purchase.view')) {
            $po = PurchaseOrder::query()
                ->forCompany($companyId)
                ->whereRaw('UPPER(po_number) = ?', [$code])
                ->first();
            if ($po !== null) {
                return redirect()->route('purchase.orders.show', $po);
            }

            $grn = GoodsReceipt::query()
                ->forCompany($companyId)
                ->whereRaw('UPPER(grn_number) = ?', [$code])
                ->first();
            if ($grn !== null) {
                return redirect()->route('purchase.grns.show', $grn);
            }
        }

        if ($user->can('sales.view')) {
            $so = SalesOrder::query()
                ->forCompany($companyId)
                ->whereRaw('UPPER(so_number) = ?', [$code])
                ->first();
            if ($so !== null) {
                return redirect()->route('sales.orders.show', $so);
            }
        }

        return back()->with('error', "No matching record found for '{$code}' in your active company.");
    }

    public function packageSlip(InventoryPackage $package): View
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $package->company_id === $companyId, 403);

        $package->load(['product', 'variant', 'stockUnit']);
        $godown = $package->godown_id ? Godown::find($package->godown_id) : null;
        $location = $package->location_id ? Location::find($package->location_id) : null;

        return view('floor.package-slip', [
            'package' => $package,
            'godown' => $godown,
            'location' => $location,
        ]);
    }

    public function jobCardSlip(ProductionOrder $productionOrder): View
    {
        $companyId = $this->scope()->id();
        abort_unless($companyId !== null && (int) $productionOrder->company_id === $companyId, 403);

        $productionOrder->load([
            'product',
            'variant',
            'stockUnit',
            'department',
            'route',
            'bomVersion.header',
            'stages',
            'materialRequirements.product',
            'materialRequirements.stockUnit',
        ]);

        return view('floor.job-card-slip', [
            'order' => $productionOrder,
            'tpl' => app(SuperAdminDocumentTemplateResolver::class)
                ->forCompany($productionOrder->company_id, 'production_jobcard'),
        ]);
    }
}
