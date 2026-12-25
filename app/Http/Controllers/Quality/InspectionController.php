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
use App\Http\Requests\Quality\StoreInspectionRequest;
use App\Http\Requests\Quality\StoreInspectionResultsRequest;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Inspection;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QualityStandard;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Quality\QualityException;
use App\Support\Quality\QualityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Inspection records: start one against a lot, record the readings, sign it
 * off (PLAN Phase 6, M6, doc §7.5 / §13.1).
 *
 * Screens keep the direct GRN/lot → Inspection → Disposition link visible in
 * both directions: the create screen pre-fills from `?goods_receipt_id=` /
 * `?goods_receipt_item_id=`, and the show screen links back to the receipt and
 * forward to the hold it may have created.
 */
class InspectionController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = $request->string('q')->trim()->toString();
        $status = $request->string('status')->trim()->toString();
        $result = $request->string('result')->trim()->toString();

        $inspections = Inspection::query()
            ->forCompany($companyId)
            ->with(['standard', 'product', 'goodsReceipt', 'goodsReceiptItem', 'unit', 'inspector'])
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.$term.'%';
                $query->where(fn ($q) => $q->where('inspection_number', 'like', $like)
                    ->orWhere('lot_reference', 'like', $like)
                    ->orWhere('defect_summary', 'like', $like)
                    ->orWhereHas('product', fn ($sq) => $sq->where('name', 'like', $like)->orWhere('code', 'like', $like))
                    ->orWhereHas('goodsReceipt', fn ($sq) => $sq->where('grn_number', 'like', $like)));
            })
            ->when($status !== '' && in_array($status, Inspection::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when($result !== '' && in_array($result, Inspection::RESULTS, true), fn ($q) => $q->where('result', $result))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('quality.inspections.index', [
            'inspections' => $inspections,
            'term' => $term,
            'status' => $status,
            'result' => $result,
            'statuses' => Inspection::STATUSES,
            'results' => Inspection::RESULTS,
        ]);
    }

    public function create(Request $request): View
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — inspections belong to a company.');
        }

        $companyId = $this->scope()->id();

        $prefill = [
            'goods_receipt_id' => $request->integer('goods_receipt_id') ?: null,
            'goods_receipt_item_id' => $request->integer('goods_receipt_item_id') ?: null,
            'product_id' => $request->integer('product_id') ?: null,
        ];

        // A receipt line already knows its receipt and product — carrying them
        // over is what makes "GRN → Inspection" a link instead of a re-typing.
        if ($prefill['goods_receipt_item_id'] !== null) {
            $line = GoodsReceiptItem::query()
                ->forCompany($companyId)
                ->find($prefill['goods_receipt_item_id']);

            if ($line === null) {
                return redirect()->route('quality.inspections.create')
                    ->with('error', 'That receipt line was not found in this company.');
            }

            $prefill['goods_receipt_id'] = $line->goods_receipt_id;
            $prefill['product_id'] = $line->product_id;
        }

        $grns = GoodsReceipt::query()->forCompany($companyId)->orderByDesc('id')->get(['id', 'grn_number', 'status']);

        $lines = GoodsReceiptItem::query()
            ->forCompany($companyId)
            ->whereIn('goods_receipt_id', $grns->pluck('id'))
            ->with('product:id,code,name')
            ->orderBy('goods_receipt_id')
            ->orderBy('line_no')
            ->get()
            ->map(fn (GoodsReceiptItem $line) => [
                'id' => $line->id,
                'goods_receipt_id' => $line->goods_receipt_id,
                'product_id' => $line->product_id,
                'product_variant_id' => $line->product_variant_id,
                'unit_id' => $line->unit_id,
                'held_quantity' => (float) $line->held_quantity,
                'label' => sprintf(
                    'Line %d — %s (held %s)',
                    $line->line_no,
                    $line->product?->name ?? 'Product #'.$line->product_id,
                    rtrim(rtrim(number_format((float) $line->held_quantity, 6, '.', ''), '0'), '.'),
                ),
            ])
            ->values();

        return view('quality.inspections.create', $this->formData($prefill) + [
            'grns' => $grns,
            'lines' => $lines,
        ]);
    }

    public function store(StoreInspectionRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();
        $data = $request->validated();

        $line = null;
        if (! empty($data['goods_receipt_item_id'])) {
            $line = GoodsReceiptItem::query()->forCompany($companyId)->find($data['goods_receipt_item_id']);

            if ($line === null) {
                return back()->withInput()->with('error', 'That receipt line was not found in this company.');
            }
        }

        $standard = ! empty($data['quality_standard_id'])
            ? QualityStandard::query()->forCompany($companyId)->find($data['quality_standard_id'])
            : null;

        $inspection = Inspection::create(array_merge($data, [
            'company_id' => $companyId,
            'inspection_number' => app(QualityService::class)->nextInspectionNumber($companyId),
            // The narrowest link is authoritative: a chosen line decides the
            // receipt, the product and the variant it was received as.
            'goods_receipt_id' => $line?->goods_receipt_id ?? ($data['goods_receipt_id'] ?? null),
            'product_id' => $line?->product_id ?? ($data['product_id'] ?? null),
            'product_variant_id' => $line?->product_variant_id ?? ($data['product_variant_id'] ?? null),
            'inspection_stage' => $data['inspection_stage'] ?? $standard?->inspection_stage ?? QualityStandard::STAGE_RECEIPT,
            'status' => Inspection::STATUS_DRAFT,
            'result' => Inspection::RESULT_PENDING,
            'inspected_by' => $request->user()->id,
            'inspected_at' => now(),
        ]));

        return redirect()
            ->route('quality.inspections.show', $inspection)
            ->with('success', "Inspection {$inspection->inspection_number} opened — record the readings, then sign it off.");
    }

    public function show(Inspection $inspection): View
    {
        $this->denyUnlessInScope($inspection);

        $inspection->load([
            'standard.criteria.unit',
            'product',
            'variant',
            'unit',
            'goodsReceipt.supplier',
            'goodsReceiptItem',
            'inventoryPackage',
            'inspector',
            'completer',
            'results.unit',
            'dispositions.godown',
            'dispositions.location',
            'dispositions.inspection',
            'dispositions.disposer',
            'attachments.uploader',
        ]);

        $service = app(QualityService::class);

        // Rows the operator fills in: every criterion of the standard, with
        // whatever has already been measured merged back onto it.
        $measured = $inspection->results->keyBy('quality_criterion_id');
        $criteria = $inspection->standard?->criteria
            ?? collect();

        $readingRows = $criteria->map(fn ($criterion) => [
            'criterion' => $criterion,
            'result' => $measured->get($criterion->id),
        ])->values();

        // A line-level hold shows the equation the disposition must satisfy.
        $line = $inspection->goodsReceiptItem;
        $totals = $line !== null && (float) $line->held_quantity > 0
            ? $service->dispositionTotals($line)
            : null;

        return view('quality.inspections.show', [
            'inspection' => $inspection,
            'readingRows' => $readingRows,
            'results' => $inspection->results,
            'line' => $line,
            'totals' => $totals,
            'dispositions' => $inspection->dispositions,
            'resultLabels' => [
                Inspection::RESULT_PENDING => 'Pending',
                Inspection::RESULT_PASS => 'Pass',
                Inspection::RESULT_FAIL => 'Fail',
                Inspection::RESULT_HOLD => 'Hold',
            ],
        ]);
    }

    public function storeResults(StoreInspectionResultsRequest $request, Inspection $inspection): RedirectResponse
    {
        try {
            app(QualityService::class)->saveResults($inspection, $request->validated('results', []), $request->user());
        } catch (QualityException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('quality.inspections.show', $inspection)
            ->with('success', 'Readings saved — the criterion bands were snapshotted onto each row.');
    }

    public function complete(Request $request, Inspection $inspection): RedirectResponse
    {
        $this->denyUnlessInScope($inspection);

        $data = $request->validate([
            'result' => ['required', 'string', Rule::in([Inspection::RESULT_PASS, Inspection::RESULT_FAIL, Inspection::RESULT_HOLD])],
            'accepted_quantity' => ['required', 'numeric', 'gte:0', 'max:1000000000'],
            'rejected_quantity' => ['required', 'numeric', 'gte:0', 'max:1000000000'],
            'held_quantity' => ['required', 'numeric', 'gte:0', 'max:1000000000'],
            'defect_summary' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $inspection = app(QualityService::class)->complete($inspection, $data, $request->user());
        } catch (QualityException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        $message = "Inspection {$inspection->inspection_number} completed: ".strtoupper($inspection->result).'.';

        if ((float) $inspection->held_quantity > 0) {
            $message .= ' Held quantity is waiting on a disposition.';
        }

        return redirect()
            ->route('quality.inspections.show', $inspection)
            ->with('success', $message);
    }

    /** @return array<string, mixed> */
    private function formData(array $prefill): array
    {
        $companyId = $this->scope()->id();

        $standards = QualityStandard::query()
            ->forCompany($companyId)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'applies_to', 'inspection_stage', 'product_id', 'product_type_id', 'goods_receipt_id']);

        return [
            'prefill' => $prefill,
            'standards' => $standards,
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'product_type_id']),
            'variants' => ProductVariant::query()->forCompany($companyId)->where('is_active', true)->orderBy('sku')->get(['id', 'product_id', 'sku', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
            'packages' => InventoryPackage::query()->forCompany($companyId)->where('status', 'open')->orderByDesc('id')->get(['id', 'package_code', 'product_id']),
            'stages' => QualityStandard::STAGES,
            'stageLabels' => [
                QualityStandard::STAGE_RECEIPT => 'Incoming / receipt',
                QualityStandard::STAGE_IN_PROCESS => 'In process',
                QualityStandard::STAGE_FINAL => 'Final',
            ],
        ];
    }

    private function denyUnlessInScope(Inspection $inspection): void
    {
        abort_unless($inspection->company_id === $this->scope()->id(), 403, 'This inspection belongs to another company.');
    }
}
