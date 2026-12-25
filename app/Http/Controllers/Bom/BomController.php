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

namespace App\Http\Controllers\Bom;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bom\StoreBomRequest;
use App\Http\Requests\Bom\UpdateBomVersionRequest;
use App\Models\BomHeader;
use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Models\BomVersion;
use App\Models\Branch;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Support\Bom\BomException;
use App\Support\Bom\BomExplosionService;
use App\Support\Bom\BomService;
use App\Support\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Bill-of-materials screens (PLAN Phase 7, M7).
 *
 * A BOM is a versioned recipe: draft versions are editable, approved versions
 * are immutable and carry an effective window, and a version-specific header
 * takes precedence over the product-level one. Explosions always read through
 * {@see BomExplosionService} so the screen and production share one truth.
 */
class BomController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();
        $term = trim((string) $request->query('q', ''));

        $boms = BomHeader::query()
            ->forCompany($companyId)
            ->when($term !== '', fn ($query) => $query->where(fn ($where) => $where
                ->where('code', 'like', '%'.$term.'%')
                ->orWhere('name', 'like', '%'.$term.'%')
                ->orWhere('description', 'like', '%'.$term.'%')))
            ->with(['product', 'variant', 'versions.yieldUnit', 'versions.items'])
            ->orderBy('code')
            ->get();

        return view('bom.index', [
            'boms' => $boms,
            'term' => $term,
        ]);
    }

    public function create(): View
    {
        return view('bom.create', $this->formData());
    }

    public function store(StoreBomRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['company_id'] = $this->scope()->id();
        $data['items'] = $this->normaliseItems($data['items'] ?? []);

        try {
            $bom = app(BomService::class)->createBom($data, $request->user());
        } catch (BomException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('bom.show', $bom)
            ->with('success', "BOM {$bom->code} created as draft v1 with ".count($data['items']).' component(s).');
    }

    public function show(Request $request, BomHeader $bom): View
    {
        $this->denyUnlessInScope($bom);
        $bom->load(['product', 'variant', 'versions.yieldUnit', 'versions.items.componentProduct', 'versions.items.unit', 'versions.items.formula']);

        $version = $this->resolveSelectedVersion($bom, $request);

        return view('bom.show', $this->showData($bom, $version));
    }

    public function edit(BomHeader $bom, BomVersion $version): View|RedirectResponse
    {
        $this->denyUnlessInScope($bom);
        $bom->load(['product', 'variant', 'versions.yieldUnit', 'versions.items.componentProduct', 'versions.items.unit', 'versions.items.formula']);
        $this->assertVersionBelongs($bom, $version);

        if ($version->status !== BomVersion::STATUS_DRAFT) {
            return redirect()
                ->route('bom.show', ['bom' => $bom, 'version' => $version->id])
                ->with('error', "v{$version->version_no} is {$version->status}; clone a new draft to change it.");
        }

        $version->load(['items.formulaMappings', 'items.substitutions', 'items.componentVariant', 'items.formulaVersion']);

        return view('bom.edit', $this->formData($bom) + [
            'bom' => $bom,
            'version' => $version,
        ]);
    }

    public function update(UpdateBomVersionRequest $request, BomHeader $bom, BomVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($bom);
        $this->assertVersionBelongs($bom, $version);

        $data = $request->validated();

        if (array_key_exists('items', $data)) {
            $data['items'] = $this->normaliseItems($data['items'] ?? []);
        }

        try {
            $version = app(BomService::class)->updateVersion($version, $data, $request->user());
        } catch (BomException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('bom.show', ['bom' => $bom, 'version' => $version->id])
            ->with('success', "Draft v{$version->version_no} saved.");
    }

    public function storeVersion(Request $request, BomHeader $bom): RedirectResponse
    {
        $this->denyUnlessInScope($bom);

        try {
            $version = app(BomService::class)->createNewVersion($bom, $request->user());
        } catch (BomException|QueryException $exception) {
            return back()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('bom.show', ['bom' => $bom, 'version' => $version->id])
            ->with('success', "Draft v{$version->version_no} cloned — edit it, then approve.");
    }

    public function approve(Request $request, BomHeader $bom, BomVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($bom);
        $this->assertVersionBelongs($bom, $version);

        $data = $request->validate([
            'effective_from' => ['nullable', 'date'],
            'effective_to' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);

        try {
            $approved = app(BomService::class)->approve(
                $version,
                $request->user(),
                $data['effective_from'] ?? null,
                $data['effective_to'] ?? null,
            );
        } catch (BomException|QueryException $exception) {
            return back()->withInput()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('bom.show', ['bom' => $bom, 'version' => $approved->id])
            ->with('success', "v{$approved->version_no} approved — effective {$approved->effective_from?->toDateString()}.");
    }

    public function retire(Request $request, BomHeader $bom, BomVersion $version): RedirectResponse
    {
        $this->denyUnlessInScope($bom);
        $this->assertVersionBelongs($bom, $version);

        try {
            $retired = app(BomService::class)->retire($version, $request->user());
        } catch (BomException|QueryException $exception) {
            return back()->with('error', $this->messageFor($exception));
        }

        return redirect()
            ->route('bom.show', ['bom' => $bom, 'version' => $retired->id])
            ->with('success', "v{$retired->version_no} retired.");
    }

    public function explode(Request $request, BomHeader $bom): View|RedirectResponse
    {
        $this->denyUnlessInScope($bom);
        $bom->load(['product', 'variant', 'versions.yieldUnit', 'versions.items.componentProduct', 'versions.items.unit', 'versions.items.formula']);

        $data = $request->validate([
            'target_quantity' => ['required', 'numeric', 'min:0.000001'],
            'as_of' => ['nullable', 'date'],
            'version_id' => ['nullable', 'integer'],
        ]);

        $version = $this->resolveSelectedVersion($bom, $request);
        $asOf = isset($data['as_of']) ? Carbon::parse($data['as_of']) : null;

        try {
            $result = app(BomExplosionService::class)->explode(
                version: $version,
                targetQty: (float) $data['target_quantity'],
                asOf: $asOf,
                persistSnapshots: false,
                actor: $request->user(),
                allowDraftPreview: $version->status !== BomVersion::STATUS_APPROVED,
            );
        } catch (BomException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return view('bom.show', $this->showData($bom, $version) + [
            'explosion' => $result,
            'explosionQuantity' => (float) $data['target_quantity'],
            'explosionAsOf' => ($asOf ?? now())->toDateString(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function showData(BomHeader $bom, BomVersion $version): array
    {
        $version->loadMissing([
            'yieldUnit',
            'items.componentProduct',
            'items.componentVariant',
            'items.unit',
            'items.formula',
            'items.formulaVersion',
            'items.formulaMappings',
            'items.substitutions.substituteProduct',
            'items.substitutions.unit',
            'attachments',
        ]);

        return [
            'bom' => $bom,
            'version' => $version,
            'versions' => $bom->versions,
            'attachments' => $version->attachments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?BomHeader $bom = null): array
    {
        $companyId = $this->scope()->id();

        $formulas = Formula::query()
            ->forCompany($companyId)
            ->with(['versions.outputUnit'])
            ->orderBy('code')
            ->get();

        return [
            'bom' => $bom,
            'products' => Product::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'variants' => ProductVariant::query()->forCompany($companyId)->where('is_active', true)->orderBy('sku')->get(['id', 'product_id', 'sku', 'name']),
            'branches' => Branch::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('sort_order')->get(['id', 'code', 'name', 'symbol']),
            'formulas' => $formulas,
            'formulaVersions' => FormulaVersion::query()->whereIn('formula_id', $formulas->pluck('id'))->orderBy('version_no')->get(['id', 'formula_id', 'version_no', 'status']),
            'attributes' => ProductAttribute::query()->forCompany($companyId)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'quantityModes' => BomItem::MODES,
            'mappingSources' => BomItemFormulaMapping::SOURCES,
        ];
    }

    private function resolveSelectedVersion(BomHeader $bom, Request $request): BomVersion
    {
        $versions = $bom->versions;

        if ($versions->isEmpty()) {
            abort(404, 'This BOM has no versions.');
        }

        $requested = (int) $request->input('version_id', $request->query('version', 0));

        if ($requested > 0) {
            $match = $versions->firstWhere('id', $requested);

            if ($match !== null) {
                return $match;
            }
        }

        return $versions->first();
    }

    private function denyUnlessInScope(BomHeader $bom): void
    {
        abort_unless($bom->company_id === $this->scope()->id(), 403, 'This BOM belongs to another company.');
    }

    private function assertVersionBelongs(BomHeader $bom, BomVersion $version): void
    {
        abort_unless(
            $version->bom_header_id === $bom->id && $version->company_id === $bom->company_id,
            404,
            'That BOM version does not belong to this BOM.',
        );
    }

    /**
     * Drop blank builder rows so an untouched mapping/substitution row is not
     * treated as a half-filled record.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normaliseItems(array $items): array
    {
        $clean = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (isset($item['formula_mappings']) && is_array($item['formula_mappings'])) {
                $item['formula_mappings'] = array_values(array_filter(
                    $item['formula_mappings'],
                    fn ($mapping) => is_array($mapping) && trim((string) ($mapping['variable_code'] ?? '')) !== '',
                ));
            }

            if (isset($item['substitutions']) && is_array($item['substitutions'])) {
                $item['substitutions'] = array_values(array_filter(
                    $item['substitutions'],
                    fn ($sub) => is_array($sub) && (int) ($sub['substitute_product_id'] ?? 0) > 0,
                ));
            }

            $clean[] = $item;
        }

        return $clean;
    }

    private function messageFor(BomException|QueryException $exception): string
    {
        if ($exception instanceof QueryException) {
            return 'That change conflicts with data already on record (a BOM code may be duplicated).';
        }

        return $exception->getMessage();
    }
}
