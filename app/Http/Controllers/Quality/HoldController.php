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

namespace App\Http\Controllers\Quality;

use App\Http\Controllers\Controller;
use App\Http\Requests\Quality\DisposeHoldRequest;
use App\Models\Godown;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\QualityDisposition;
use App\Support\CurrentCompany;
use App\Support\Inventory\InventoryException;
use App\Support\Quality\QualityException;
use App\Support\Quality\QualityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The quality-hold workbench: every receipt line still holding undecided
 * quantity, the equation that must balance, and the disposition form that
 * spends it (PLAN Phase 6, M6, doc §7.5).
 *
 *     held = released + reworked + rejected + remaining
 *
 * Only `release` moves stock, and only through `QualityService` →
 * `StockPostingService::receive()` — this controller never writes balances.
 */
class HoldController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request, QualityService $service): View
    {
        $companyId = $this->scope()->id();
        $term = trim((string) $request->query('q', ''));

        $lines = GoodsReceiptItem::query()
            ->forCompany($companyId)
            ->where('held_quantity', '>', 0)
            ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                ->whereHas('product', fn ($product) => $product
                    ->where('name', 'like', '%'.$term.'%')
                    ->orWhere('code', 'like', '%'.$term.'%'))
                ->orWhereHas('goodsReceipt', fn ($receipt) => $receipt
                    ->where('grn_number', 'like', '%'.$term.'%'))))
            ->with(['goodsReceipt.supplier', 'product', 'unit'])
            ->orderByDesc('id')
            ->get();

        $holds = $lines
            ->map(fn (GoodsReceiptItem $line) => [
                'line' => $line,
                'totals' => $service->dispositionTotals($line),
            ])
            // A line whose hold is fully dispositioned is history, not work.
            ->filter(fn (array $hold) => $hold['totals']['remaining'] > 0)
            ->values();

        $inspections = $this->completedInspectionsFor($holds);

        return view('quality.holds.index', [
            'holds' => $holds,
            'term' => $term,
            'inspections' => $inspections,
            'dispositions' => $this->recentDispositions($holds),
            'godowns' => Godown::query()
                ->forCompany($companyId)
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')
                ->get(),
            'dispositionOptions' => [
                QualityDisposition::DISPOSITION_RELEASE => 'Release into stock',
                QualityDisposition::DISPOSITION_REWORK => 'Send for rework (no stock movement)',
                QualityDisposition::DISPOSITION_REJECT => 'Reject as scrap (no stock movement)',
            ],
        ]);
    }

    public function store(DisposeHoldRequest $request, GoodsReceiptItem $goodsReceiptItem): RedirectResponse
    {
        try {
            $disposition = app(QualityService::class)->disposition(
                $goodsReceiptItem,
                $request->validated(),
                $request->user(),
            );
        } catch (QualityException|InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $quantity = rtrim(rtrim(number_format((float) $disposition->quantity, 6, '.', ''), '0'), '.');

        return redirect()
            ->route('quality.holds.index')
            ->with('success', sprintf(
                '%s of line %d %s — %s.',
                $quantity,
                $goodsReceiptItem->line_no,
                $disposition->disposition === QualityDisposition::DISPOSITION_RELEASE ? 'released into stock' : 'recorded as '.$disposition->disposition,
                $disposition->inspection?->inspection_number ?? 'inspection on record',
            ));
    }

    /**
     * Completed inspections that may authorise each hold, resolved with the
     * same "narrowest link wins" rule `QualityService` enforces, so the form
     * only ever offers inspections that will actually be accepted.
     *
     * @param  Collection<int, array{line: GoodsReceiptItem, totals: array<string, float>}>  $holds
     * @return Collection<int, Collection<int, Inspection>>
     */
    private function completedInspectionsFor(Collection $holds): Collection
    {
        if ($holds->isEmpty()) {
            return collect();
        }

        $lineIds = $holds->pluck('line.id')->all();
        $grnIds = $holds->pluck('line.goods_receipt_id')->filter()->unique()->all();
        $productIds = $holds->pluck('line.product_id')->filter()->unique()->all();

        $candidates = Inspection::query()
            ->forCompany($this->scope()->id())
            ->where('status', Inspection::STATUS_COMPLETED)
            ->where(function ($query) use ($lineIds, $grnIds, $productIds): void {
                $query->whereIn('goods_receipt_item_id', $lineIds)
                    ->orWhereIn('goods_receipt_id', $grnIds)
                    ->orWhereIn('product_id', $productIds);
            })
            ->orderByDesc('id')
            ->get();

        return $holds->mapWithKeys(function (array $hold) use ($candidates) {
            $line = $hold['line'];

            $matching = $candidates->filter(function (Inspection $inspection) use ($line): bool {
                if ($inspection->goods_receipt_item_id !== null) {
                    return (int) $inspection->goods_receipt_item_id === (int) $line->id;
                }

                if ($inspection->goods_receipt_id !== null) {
                    return (int) $inspection->goods_receipt_id === (int) $line->goods_receipt_id;
                }

                if ($inspection->product_id !== null) {
                    return (int) $inspection->product_id === (int) $line->product_id;
                }

                return false;
            })->values();

            return [$line->id => $matching];
        });
    }

    /**
     * The disposition history already booked against these holds, so the
     * operator sees what the equation is made of.
     *
     * @param  Collection<int, array{line: GoodsReceiptItem, totals: array<string, float>}>  $holds
     * @return Collection<int, QualityDisposition>
     */
    private function recentDispositions(Collection $holds): Collection
    {
        if ($holds->isEmpty()) {
            return collect();
        }

        return QualityDisposition::query()
            ->forCompany($this->scope()->id())
            ->whereIn('goods_receipt_item_id', $holds->pluck('line.id'))
            ->with(['inspection:id,inspection_number,result', 'godown:id,code,name', 'location:id,code,name', 'disposer:id,name'])
            ->latest('id')
            ->get();
    }
}
