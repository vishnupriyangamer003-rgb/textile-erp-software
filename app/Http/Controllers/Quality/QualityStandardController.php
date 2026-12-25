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
use App\Http\Requests\Quality\StoreQualityStandardRequest;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\QualityCriterion;
use App\Models\QualityStandard;
use App\Models\Unit;
use App\Support\CurrentCompany;
use App\Support\Quality\QualityException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Configurable quality standards — the criteria set an inspection is measured
 * against (PLAN Phase 6, M6, doc §7.5 "criteria by product type / item /
 * receipt").
 *
 * The scope axis lives in data (`applies_to`), so no screen ever hard-codes
 * which products a rule applies to.
 */
class QualityStandardController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = trim((string) $request->query('q', ''));

        $standards = QualityStandard::query()
            ->forCompany($companyId)
            ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')
                ->orWhere('description', 'like', '%'.$term.'%')))
            ->with(['productType', 'product', 'goodsReceipt', 'branch'])
            ->withCount('criteria')
            ->orderBy('code')
            ->get();

        return view('quality.standards.index', [
            'standards' => $standards,
            'term' => $term,
            'appliesLabels' => [
                QualityStandard::APPLIES_ALL => 'Every product',
                QualityStandard::APPLIES_PRODUCT_TYPE => 'Product type',
                QualityStandard::APPLIES_PRODUCT => 'Item',
                QualityStandard::APPLIES_RECEIPT => 'Receipt',
            ],
            'stageLabels' => [
                QualityStandard::STAGE_RECEIPT => 'Incoming / receipt',
                QualityStandard::STAGE_IN_PROCESS => 'In process',
                QualityStandard::STAGE_FINAL => 'Final',
            ],
        ]);
    }

    public function create(): View
    {
        return view('quality.standards.create', $this->formData());
    }

    public function store(StoreQualityStandardRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();

        try {
            $standard = DB::transaction(function () use ($request, $companyId): QualityStandard {
                $standard = QualityStandard::create(array_merge($this->headerData($request), [
                    'company_id' => $companyId,
                    'is_active' => $request->boolean('is_active', true),
                ]));

                $this->syncCriteria($standard, $request->validated('criteria', []));

                return $standard;
            });
        } catch (QualityException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('quality.standards.show', $standard)
            ->with('success', "Quality standard {$standard->code} saved with {$standard->criteria()->count()} criteria.");
    }

    public function show(QualityStandard $standard): View
    {
        $this->denyUnlessInScope($standard);

        $standard->load([
            'criteria.unit',
            'productType',
            'product',
            'goodsReceipt',
            'branch',
            'inspections' => fn ($query) => $query->latest('id')->limit(15),
            'inspections.product',
            'inspections.goodsReceipt',
        ]);

        return view('quality.standards.show', [
            'standard' => $standard,
            'inspections' => $standard->inspections,
        ]);
    }

    public function edit(QualityStandard $standard): View
    {
        $this->denyUnlessInScope($standard);

        $standard->load('criteria');

        return view('quality.standards.edit', $this->formData($standard) + ['standard' => $standard]);
    }

    public function update(StoreQualityStandardRequest $request, QualityStandard $standard): RedirectResponse
    {
        $this->denyUnlessInScope($standard);

        try {
            DB::transaction(function () use ($request, $standard): void {
                $standard->update(array_merge($this->headerData($request), [
                    'is_active' => $request->boolean('is_active', $standard->is_active),
                ]));

                $this->syncCriteria($standard, $request->validated('criteria', []));
            });
        } catch (QualityException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('quality.standards.show', $standard)
            ->with('success', "Quality standard {$standard->code} updated.");
    }

    /**
     * The header columns only — criteria are handled by {@see syncCriteria()}.
     *
     * @return array<string, mixed>
     */
    private function headerData(StoreQualityStandardRequest $request): array
    {
        $data = $request->validated();
        unset($data['criteria']);

        return $data;
    }

    /**
     * Create / update / retire the criteria rows of one standard.
     *
     * Rows posted with an `id` are updated in place, new rows are appended and
     * rows left off the form are deleted — unless a recorded reading still
     * references them, in which case the edit is refused rather than silently
     * leaving a criterion the operator believes they removed.
     *
     * @param  array<int, array<string, mixed>>  $criteria
     *
     * @throws QualityException
     */
    private function syncCriteria(QualityStandard $standard, array $criteria): void
    {
        $kept = [];

        foreach (array_values($criteria) as $index => $row) {
            $numeric = in_array($row['data_type'], [
                QualityCriterion::TYPE_DECIMAL,
                QualityCriterion::TYPE_INTEGER,
                QualityCriterion::TYPE_MEASUREMENT,
            ], true);

            $attributes = [
                'company_id' => (int) $standard->company_id,
                'quality_standard_id' => $standard->id,
                'name' => $row['name'],
                'data_type' => $row['data_type'],
                'unit_id' => $row['unit_id'] ?? null,
                'min_value' => $numeric ? ($row['min_value'] ?? null) : null,
                'max_value' => $numeric ? ($row['max_value'] ?? null) : null,
                'is_mandatory' => (bool) ($row['is_mandatory'] ?? false),
                'sort_order' => (int) ($row['sort_order'] ?? $index + 1),
                'help_text' => $row['help_text'] ?? null,
            ];

            $id = (int) ($row['id'] ?? 0);

            if ($id > 0) {
                $existing = QualityCriterion::query()
                    ->where('id', $id)
                    ->where('quality_standard_id', $standard->id)
                    ->first();

                if ($existing === null) {
                    throw new QualityException('That criterion belongs to a different standard.');
                }

                $existing->update($attributes);
                $kept[] = $existing->id;

                continue;
            }

            $kept[] = QualityCriterion::create($attributes)->id;
        }

        $orphans = QualityCriterion::query()
            ->where('quality_standard_id', $standard->id)
            ->when($kept !== [], fn ($query) => $query->whereNotIn('id', $kept))
            ->get();

        foreach ($orphans as $orphan) {
            try {
                $orphan->delete();
            } catch (QueryException) {
                throw new QualityException(
                    "Criterion \"{$orphan->name}\" already has recorded readings and cannot be removed — retire the standard instead.",
                );
            }
        }
    }

    /** @return array<string, mixed> */
    private function formData(?QualityStandard $standard = null): array
    {
        $companyId = $this->scope()->id();

        return [
            'productTypes' => ProductType::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'product_type_id']),
            'receipts' => GoodsReceipt::query()->forCompany($companyId)->orderByDesc('id')->get(['id', 'grn_number', 'status']),
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
            'dataTypes' => QualityCriterion::DATA_TYPES,
            'appliesTo' => QualityStandard::APPLIES_TO,
            'stages' => QualityStandard::STAGES,
            'standard' => $standard,
        ];
    }

    private function denyUnlessInScope(QualityStandard $standard): void
    {
        abort_unless($standard->company_id === $this->scope()->id(), 403, 'This quality standard belongs to another company.');
    }

    private function messageFor(QualityException|QueryException $exception): string
    {
        if ($exception instanceof QueryException) {
            return 'That change conflicts with data already on record (a criterion name may be duplicated, or a record still references it).';
        }

        return $exception->getMessage();
    }
}
