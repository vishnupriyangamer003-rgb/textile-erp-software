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

namespace App\Support\Reports;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\BomVersion;
use App\Models\DispatchItem;
use App\Models\FormulaVersion;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\ProductionOrder;
use App\Models\ProductionStageBalance;
use App\Models\ProductUnitSetting;
use App\Models\PurchaseOrderItem;
use App\Models\QualityDisposition;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ten quantity-only operational report groups + five KPI dashboards (PLAN Phase 11, M11).
 *
 * Every figure is read-only and derived directly from the authoritative ledger
 * and domain tables so report totals always reconcile with the screens.
 */
class ReportService
{
    /** @var array<string, array{title: string, group: string, description: string}> */
    public const REPORTS = [
        'stock_balance' => [
            'title' => 'Stock Balance by Address',
            'group' => 'Inventory',
            'description' => 'On-hand, reserved, and available stock per product and godown/location.',
        ],
        'stock_ledger' => [
            'title' => 'Stock Movement Ledger',
            'group' => 'Inventory',
            'description' => 'Inward, outward, transfer, correction and reservation movements, in the order they happened.',
        ],
        'purchase_summary' => [
            'title' => 'Purchase & GRN Summary',
            'group' => 'Purchase',
            'description' => 'Ordered, received, and pending quantities across purchase orders.',
        ],
        'quality_holds' => [
            'title' => 'Quality Inspections & Holds',
            'group' => 'Quality',
            'description' => 'Held receipt quantities with released, reworked, rejected, and remaining totals.',
        ],
        'formula_bom_usage' => [
            'title' => 'Formulas & BOM Versions',
            'group' => 'Engineering',
            'description' => 'Approved and draft formula/BOM versions with component counts.',
        ],
        'sales_allocations' => [
            'title' => 'Sales Orders & Shortfalls',
            'group' => 'Sales',
            'description' => 'Ordered, allocated, dispatched, and production-shortfall quantities.',
        ],
        'dispatch_register' => [
            'title' => 'Dispatch Register',
            'group' => 'Sales',
            'description' => 'Dispatched finished goods by customer, order, and godown.',
        ],
        'production_consumption' => [
            'title' => 'Manufacturing Consumption & Output',
            'group' => 'Manufacturing',
            'description' => 'Planned, good output, rejected, and scrap quantities by manufacturing order.',
        ],
        'wip_stage_balances' => [
            'title' => 'WIP Stage & Department Balances',
            'group' => 'Routes & WIP',
            'description' => 'Live work-in-progress across stages and departments (good, rework, rejected, scrap).',
        ],
        'audit_summary' => [
            'title' => 'Audit & Control Trail',
            'group' => 'Controls',
            'description' => 'Recent create/update/delete/override audit entries and actors.',
        ],
    ];

    /**
     * Five high-level KPI dashboards (PLAN Phase 11).
     *
     * @return array<string, array{title: string, metrics: array<int, array{label: string, value: string}>}>
     */
    public function kpiDashboards(int $companyId): array
    {
        $stock = StockBalance::query()
            ->forCompany($companyId)
            ->selectRaw('COALESCE(SUM(quantity), 0) as on_hand, COALESCE(SUM(reserved), 0) as reserved')
            ->first();

        $onHand = (float) ($stock->on_hand ?? 0);
        $reserved = (float) ($stock->reserved ?? 0);

        $held = (float) GoodsReceiptItem::query()->forCompany($companyId)->sum('held_quantity');
        $disposed = (float) QualityDisposition::query()->forCompany($companyId)->sum('quantity');

        $wipGood = (float) ProductionStageBalance::query()->forCompany($companyId)->sum('good_quantity');
        $wipRework = (float) ProductionStageBalance::query()->forCompany($companyId)->sum('rework_quantity');

        return [
            'inventory' => [
                'title' => '1. Inventory KPI',
                'metrics' => [
                    ['label' => 'On-hand', 'value' => $this->fmt($onHand)],
                    ['label' => 'Reserved', 'value' => $this->fmt($reserved)],
                    ['label' => 'Available', 'value' => $this->fmt($onHand - $reserved)],
                ],
            ],
            'purchase_quality' => [
                'title' => '2. Purchase & Quality KPI',
                'metrics' => [
                    ['label' => 'Open PO lines', 'value' => (string) PurchaseOrderItem::query()->forCompany($companyId)->whereRaw('received_quantity < ordered_quantity')->count()],
                    ['label' => 'Inspections', 'value' => (string) Inspection::query()->forCompany($companyId)->count()],
                    ['label' => 'Remaining QA hold', 'value' => $this->fmt(max(0, $held - $disposed))],
                ],
            ],
            'sales_dispatch' => [
                'title' => '3. Sales & Dispatch KPI',
                'metrics' => [
                    ['label' => 'SO lines', 'value' => (string) SalesOrderItem::query()->forCompany($companyId)->count()],
                    ['label' => 'Open shortfalls', 'value' => (string) SalesProductionRequirement::query()->forCompany($companyId)->whereIn('status', ['pending', 'linked_to_production'])->count()],
                    ['label' => 'Dispatched lines', 'value' => (string) DispatchItem::query()->forCompany($companyId)->count()],
                ],
            ],
            'manufacturing_wip' => [
                'title' => '4. Production & Floor Progress',
                'metrics' => [
                    ['label' => 'Active MOs', 'value' => (string) ProductionOrder::query()->forCompany($companyId)->where('status', ProductionOrder::STATUS_IN_PROGRESS)->count()],
                    ['label' => 'WIP good', 'value' => $this->fmt($wipGood)],
                    ['label' => 'WIP rework', 'value' => $this->fmt($wipRework)],
                ],
            ],
            'controls' => [
                'title' => '5. Controls & Audit KPI',
                'metrics' => [
                    ['label' => 'Pending approvals', 'value' => (string) ApprovalRequest::query()->forCompany($companyId)->where('status', ApprovalRequest::STATUS_PENDING)->count()],
                    ['label' => 'Audit events', 'value' => (string) AuditLog::query()->where('company_id', $companyId)->count()],
                    ['label' => 'Approved BOMs', 'value' => (string) BomVersion::query()->forCompany($companyId)->where('status', 'approved')->count()],
                ],
            ],
        ];
    }

    /**
     * Run one of the 10 reports for `$companyId`.
     *
     * @param  array<string, mixed>  $filters
     * @return array{key: string, title: string, group: string, description: string, columns: list<string>, rows: list<list<string>>, totals: array<string, string>}
     */
    public function run(int $companyId, string $reportKey, array $filters = []): array
    {
        if (! isset(self::REPORTS[$reportKey])) {
            throw new InvalidArgumentException("Unknown report '{$reportKey}'.");
        }

        $meta = self::REPORTS[$reportKey];
        $q = trim((string) ($filters['q'] ?? ''));

        $result = match ($reportKey) {
            'stock_balance' => $this->stockBalance($companyId, $q),
            'stock_ledger' => $this->stockLedger($companyId, $q),
            'purchase_summary' => $this->purchaseSummary($companyId, $q),
            'quality_holds' => $this->qualityHolds($companyId, $q),
            'formula_bom_usage' => $this->formulaBomUsage($companyId, $q),
            'sales_allocations' => $this->salesAllocations($companyId, $q),
            'dispatch_register' => $this->dispatchRegister($companyId, $q),
            'production_consumption' => $this->productionConsumption($companyId, $q),
            'wip_stage_balances' => $this->wipStageBalances($companyId, $q),
            'audit_summary' => $this->auditSummary($companyId, $q),
        };

        return array_merge(['key' => $reportKey], $meta, $result);
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function stockBalance(int $companyId, string $q): array
    {
        $unitMap = ProductUnitSetting::query()
            ->forCompany($companyId)
            ->with('stockUnit')
            ->get()
            ->keyBy('product_id');

        $items = StockBalance::query()
            ->forCompany($companyId)
            ->with(['product', 'variant', 'godown', 'location'])
            ->when($q !== '', fn ($query) => $query->whereHas('product', fn ($p) => $p->where('code', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))
            ->orderBy('product_id')
            ->get();

        $rows = [];
        $sumOnHand = 0.0;
        $sumReserved = 0.0;

        foreach ($items as $b) {
            $onHand = (float) $b->quantity;
            $reserved = (float) $b->reserved;
            $sumOnHand += $onHand;
            $sumReserved += $reserved;

            $rows[] = [
                $b->product?->code ?? '—',
                $b->product?->name ?? '—',
                $b->variant?->sku ?? '—',
                $b->godown?->code ?? '—',
                $b->location?->code ?? '—',
                $unitMap->get($b->product_id)?->stockUnit?->code ?? '—',
                $this->fmt($onHand),
                $this->fmt($reserved),
                $this->fmt($onHand - $reserved),
            ];
        }

        return [
            'columns' => ['Code', 'Product', 'Variant', 'Godown', 'Location', 'Unit', 'On-hand', 'Reserved', 'Available'],
            'rows' => $rows,
            'totals' => [
                'On-hand' => $this->fmt($sumOnHand),
                'Reserved' => $this->fmt($sumReserved),
                'Available' => $this->fmt($sumOnHand - $sumReserved),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function stockLedger(int $companyId, string $q): array
    {
        $items = StockMovement::query()
            ->forCompany($companyId)
            ->with(['product', 'godown', 'location'])
            ->when($q !== '', fn ($query) => $query->where('reference', 'like', "%{$q}%"))
            ->latest('id')
            ->limit(250)
            ->get();

        $rows = [];
        foreach ($items as $m) {
            $rows[] = [
                (string) $m->id,
                $m->created_at?->format('Y-m-d H:i') ?? '—',
                $m->movement_type,
                $m->product?->code ?? '—',
                $m->godown?->code ?? '—',
                $m->location?->code ?? '—',
                $this->fmt((float) $m->quantity),
                $this->fmt((float) $m->balance_after),
                $m->reference ?? '—',
            ];
        }

        return [
            'columns' => ['ID', 'At', 'Type', 'Product', 'Godown', 'Location', 'Qty', 'After', 'Reference'],
            'rows' => $rows,
            'totals' => ['Movements' => (string) count($rows)],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function purchaseSummary(int $companyId, string $q): array
    {
        $items = PurchaseOrderItem::query()
            ->forCompany($companyId)
            ->with(['purchaseOrder.supplier', 'product', 'unit'])
            ->when($q !== '', fn ($query) => $query->whereHas('purchaseOrder', fn ($po) => $po->where('po_number', 'like', "%{$q}%")))
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $sumOrd = 0.0;
        $sumRec = 0.0;

        foreach ($items as $item) {
            $ord = (float) $item->ordered_quantity;
            $rec = (float) $item->received_quantity;
            $sumOrd += $ord;
            $sumRec += $rec;

            $rows[] = [
                $item->purchaseOrder?->po_number ?? '—',
                $item->purchaseOrder?->supplier?->name ?? '—',
                $item->purchaseOrder?->status ?? '—',
                $item->product?->code ?? '—',
                $item->unit?->code ?? '—',
                $this->fmt($ord),
                $this->fmt($rec),
                $this->fmt(max(0, $ord - $rec)),
            ];
        }

        return [
            'columns' => ['PO #', 'Supplier', 'Status', 'Product', 'Unit', 'Ordered', 'Received', 'Pending'],
            'rows' => $rows,
            'totals' => [
                'Ordered' => $this->fmt($sumOrd),
                'Received' => $this->fmt($sumRec),
                'Pending' => $this->fmt(max(0, $sumOrd - $sumRec)),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function qualityHolds(int $companyId, string $q): array
    {
        $lines = GoodsReceiptItem::query()
            ->forCompany($companyId)
            ->where('held_quantity', '>', 0)
            ->with(['goodsReceipt', 'product', 'unit'])
            ->when($q !== '', fn ($query) => $query->whereHas('goodsReceipt', fn ($grn) => $grn->where('grn_number', 'like', "%{$q}%")))
            ->orderByDesc('id')
            ->get();

        $dispositionsByLine = QualityDisposition::query()
            ->forCompany($companyId)
            ->select('goods_receipt_item_id', 'disposition', DB::raw('SUM(quantity) as total'))
            ->groupBy('goods_receipt_item_id', 'disposition')
            ->get()
            ->groupBy('goods_receipt_item_id');

        $rows = [];
        $sumHeld = 0.0;
        $sumRemaining = 0.0;

        foreach ($lines as $line) {
            $held = (float) $line->held_quantity;
            $byType = ($dispositionsByLine->get($line->id) ?? collect())->pluck('total', 'disposition');
            $rel = (float) ($byType[QualityDisposition::DISPOSITION_RELEASE] ?? 0);
            $rew = (float) ($byType[QualityDisposition::DISPOSITION_REWORK] ?? 0);
            $rej = (float) ($byType[QualityDisposition::DISPOSITION_REJECT] ?? 0);
            $rem = max(0, round($held - ($rel + $rew + $rej), 6));

            $sumHeld += $held;
            $sumRemaining += $rem;

            $rows[] = [
                $line->goodsReceipt?->grn_number ?? '—',
                (string) $line->line_no,
                $line->product?->code ?? '—',
                $line->unit?->code ?? '—',
                $this->fmt($held),
                $this->fmt($rel),
                $this->fmt($rew),
                $this->fmt($rej),
                $this->fmt($rem),
            ];
        }

        return [
            'columns' => ['GRN #', 'Line', 'Product', 'Unit', 'Held', 'Released', 'Reworked', 'Rejected', 'Remaining'],
            'rows' => $rows,
            'totals' => [
                'Held' => $this->fmt($sumHeld),
                'Remaining' => $this->fmt($sumRemaining),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function formulaBomUsage(int $companyId, string $q): array
    {
        $formulas = FormulaVersion::query()
            ->forCompany($companyId)
            ->with('formula')
            ->when($q !== '', fn ($query) => $query->whereHas('formula', fn ($f) => $f->where('code', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))
            ->get();

        $boms = BomVersion::query()
            ->forCompany($companyId)
            ->with(['header.product'])
            ->withCount('items')
            ->when($q !== '', fn ($query) => $query->whereHas('header', fn ($b) => $b->where('code', 'like', "%{$q}%")))
            ->get();

        $rows = [];
        foreach ($formulas as $fv) {
            $rows[] = [
                'Formula',
                $fv->formula?->code ?? '—',
                $fv->formula?->name ?? '—',
                'v'.$fv->version_number,
                $fv->status,
                $fv->expression,
            ];
        }
        foreach ($boms as $bv) {
            $rows[] = [
                'BOM',
                $bv->header?->code ?? '—',
                $bv->header?->product?->name ?? '—',
                'v'.$bv->version_number,
                $bv->status,
                $bv->items_count.' item(s)',
            ];
        }

        return [
            'columns' => ['Kind', 'Code', 'Name / Product', 'Version', 'Status', 'Detail'],
            'rows' => $rows,
            'totals' => [
                'Formulas' => (string) $formulas->count(),
                'BOMs' => (string) $boms->count(),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function salesAllocations(int $companyId, string $q): array
    {
        $items = SalesOrderItem::query()
            ->forCompany($companyId)
            ->with(['salesOrder.customer', 'product', 'stockUnit'])
            ->withSum('allocations', 'allocated_stock_quantity')
            ->when($q !== '', fn ($query) => $query->whereHas('salesOrder', fn ($so) => $so->where('so_number', 'like', "%{$q}%")))
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $sumReq = 0.0;
        $sumAlloc = 0.0;
        $sumDisp = 0.0;

        foreach ($items as $item) {
            $req = (float) $item->stock_quantity;
            $alloc = (float) ($item->allocations_sum_allocated_stock_quantity ?? 0);
            $disp = (float) $item->dispatched_quantity;
            $sumReq += $req;
            $sumAlloc += $alloc;
            $sumDisp += $disp;

            $rows[] = [
                $item->salesOrder?->so_number ?? '—',
                $item->salesOrder?->customer?->name ?? '—',
                $item->salesOrder?->status ?? '—',
                $item->product?->code ?? '—',
                $item->stockUnit?->code ?? '—',
                $this->fmt($req),
                $this->fmt($alloc),
                $this->fmt($disp),
            ];
        }

        return [
            'columns' => ['SO #', 'Customer', 'Status', 'Product', 'Unit', 'Required', 'Allocated', 'Dispatched'],
            'rows' => $rows,
            'totals' => [
                'Required' => $this->fmt($sumReq),
                'Allocated' => $this->fmt($sumAlloc),
                'Dispatched' => $this->fmt($sumDisp),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function dispatchRegister(int $companyId, string $q): array
    {
        $items = DispatchItem::query()
            ->forCompany($companyId)
            ->with(['dispatch.salesOrder.customer', 'product', 'godown', 'unit'])
            ->when($q !== '', fn ($query) => $query->whereHas('dispatch', fn ($d) => $d->where('dispatch_number', 'like', "%{$q}%")))
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $sumQty = 0.0;

        foreach ($items as $item) {
            $qty = (float) $item->quantity;
            $sumQty += $qty;

            $rows[] = [
                $item->dispatch?->dispatch_number ?? '—',
                $item->dispatch?->status ?? '—',
                $item->dispatch?->salesOrder?->so_number ?? '—',
                $item->dispatch?->salesOrder?->customer?->name ?? '—',
                $item->product?->code ?? '—',
                $item->godown?->code ?? '—',
                $item->unit?->code ?? '—',
                $this->fmt($qty),
            ];
        }

        return [
            'columns' => ['Dispatch #', 'Status', 'SO #', 'Customer', 'Product', 'Godown', 'Unit', 'Qty'],
            'rows' => $rows,
            'totals' => ['Total Qty' => $this->fmt($sumQty)],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function productionConsumption(int $companyId, string $q): array
    {
        $orders = ProductionOrder::query()
            ->forCompany($companyId)
            ->with(['product', 'stockUnit'])
            ->when($q !== '', fn ($query) => $query->where('order_number', 'like', "%{$q}%"))
            ->orderByDesc('id')
            ->get();

        $rows = [];
        $sumPlanned = 0.0;
        $sumGood = 0.0;

        foreach ($orders as $order) {
            $planned = (float) $order->planned_quantity;
            $good = (float) $order->good_output_quantity;
            $sumPlanned += $planned;
            $sumGood += $good;

            $rows[] = [
                $order->order_number,
                $order->status,
                $order->method,
                $order->product?->code ?? '—',
                $order->stockUnit?->code ?? '—',
                $this->fmt($planned),
                $this->fmt($good),
                $this->fmt((float) $order->rejected_output_quantity),
                $this->fmt((float) $order->scrap_output_quantity),
            ];
        }

        return [
            'columns' => ['MO #', 'Status', 'Method', 'Product', 'Unit', 'Planned', 'Good Output', 'Rejected', 'Scrap'],
            'rows' => $rows,
            'totals' => [
                'Planned' => $this->fmt($sumPlanned),
                'Good Output' => $this->fmt($sumGood),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function wipStageBalances(int $companyId, string $q): array
    {
        $balances = ProductionStageBalance::query()
            ->forCompany($companyId)
            ->with(['productionOrder', 'stage', 'department', 'unit'])
            ->when($q !== '', fn ($query) => $query->whereHas('productionOrder', fn ($mo) => $mo->where('order_number', 'like', "%{$q}%")))
            ->orderBy('production_order_id')
            ->get();

        $rows = [];
        $sumGood = 0.0;
        $sumRework = 0.0;
        $sumRejected = 0.0;

        foreach ($balances as $b) {
            $good = (float) $b->good_quantity;
            $rew = (float) $b->rework_quantity;
            $rej = (float) $b->rejected_quantity;
            $sumGood += $good;
            $sumRework += $rew;
            $sumRejected += $rej;

            $rows[] = [
                $b->productionOrder?->order_number ?? '—',
                $b->stage?->name ?? 'Default',
                $b->department?->name ?? '—',
                $b->unit?->code ?? '—',
                $this->fmt($good),
                $this->fmt($rew),
                $this->fmt($rej),
                $this->fmt((float) $b->scrap_quantity),
            ];
        }

        return [
            'columns' => ['MO #', 'Stage', 'Department', 'Unit', 'Good', 'Rework', 'Rejected', 'Scrap'],
            'rows' => $rows,
            'totals' => [
                'Good' => $this->fmt($sumGood),
                'Rework' => $this->fmt($sumRework),
                'Rejected' => $this->fmt($sumRejected),
            ],
        ];
    }

    /** @return array{columns: list<string>, rows: list<list<string>>, totals: array<string, string>} */
    private function auditSummary(int $companyId, string $q): array
    {
        $logs = AuditLog::query()
            ->where('company_id', $companyId)
            ->with('user')
            ->when($q !== '', fn ($query) => $query->where('auditable_type', 'like', "%{$q}%")->orWhere('action', 'like', "%{$q}%"))
            ->latest('id')
            ->limit(250)
            ->get();

        $rows = [];
        foreach ($logs as $log) {
            $rows[] = [
                (string) $log->id,
                $log->created_at?->format('Y-m-d H:i') ?? '—',
                $log->action,
                $log->auditable_type,
                (string) $log->auditable_id,
                $log->user?->name ?? 'System',
            ];
        }

        return [
            'columns' => ['ID', 'At', 'Action', 'Entity', 'Record ID', 'Actor'],
            'rows' => $rows,
            'totals' => ['Events' => (string) count($rows)],
        ];
    }

    private function fmt(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.') ?: '0';
    }
}
