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

namespace App\Http\Controllers\Masters;

use App\Http\Controllers\Controller;
use App\Http\Requests\Masters\ProductRequest;
use App\Http\Requests\Masters\ProductVariantRequest;
use App\Models\BomHeader;
use App\Models\BomItem;
use App\Models\BomItemSubstitution;
use App\Models\Category;
use App\Models\DispatchItem;
use App\Models\Formula;
use App\Models\Godown;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\PurchaseOrderItem;
use App\Models\SalesOrderItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\CurrentCompany;
use App\Support\Masters\TypedAttributeValidator;
use App\Support\Masters\VariantEngine;
use App\Support\Masters\VariantException;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\SuperAdminStudioService;
use App\Support\SuperAdmin\UsageMeterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    private function scope(): CurrentCompany
    {
        return app(CurrentCompany::class);
    }

    public function index(Request $request): View
    {
        $companyId = $this->scope()->id();

        $filterableAttributes = ProductAttribute::query()
            ->forCompany($companyId)
            ->active()
            ->where('is_filterable', true)
            ->with('options')
            ->orderBy('name')
            ->get();

        $attrFilters = (array) $request->input('attr', []);

        $products = Product::query()
            ->forCompany($companyId)
            ->with(['productType', 'category'])
            ->withCount(['variants' => fn ($query) => $query->where('is_active', true)])
            ->when($request->filled('product_type_id'), fn ($q) => $q->where('product_type_id', $request->integer('product_type_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($q) => $q->where('name', 'like', $term)
                    ->orWhere('code', 'like', $term)
                    ->orWhere('barcode', 'like', $term));
            })
            ->tap(fn (Builder $query) => $this->applyAttributeFilters($query, $filterableAttributes, $attrFilters))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('masters.products.index', [
            'products' => $products,
            'productTypes' => ProductType::query()->forCompany($companyId)->orderBy('name')->get(),
            'categories' => Category::query()->forCompany($companyId)->orderBy('name')->get(),
            'categoryPaths' => Category::pathMapForCompany($companyId),
            'filterableAttributes' => $filterableAttributes,
            'attrFilters' => $attrFilters,
            'productControls' => app(SuperAdminControlResolver::class)->productControlsFor($companyId),
        ]);
    }

    public function create(): View|RedirectResponse
    {
        if (! $this->scope()->isSet()) {
            return redirect()->route('organisation.companies.index')
                ->with('error', 'Create a company first — products belong to a company.');
        }

        $productControls = app(SuperAdminControlResolver::class)->productControlsFor($this->scope()->id());
        if (! $productControls['allow_company_create']) {
            return redirect()->route('masters.products.index')
                ->with('error', 'Product creation is currently disabled by Platform Support.');
        }

        return view('masters.products.create', $this->formData() + [
            'productControls' => $productControls,
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $companyId = $this->scope()->id();
        $productControls = app(SuperAdminControlResolver::class)->productControlsFor($companyId);

        if (! $productControls['allow_company_create']) {
            return redirect()->route('masters.products.index')
                ->with('error', 'Product creation is currently disabled by Platform Support.');
        }

        try {
            app(SuperAdminControlResolver::class)->assertWithinQuota(
                $companyId,
                'max_products',
                Product::forCompany($companyId)->count(),
                'product',
            );
        } catch (SuperAdminException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $product = DB::transaction(function () use ($request, $companyId, $productControls): Product {
            $product = Product::create($request->validated() + [
                'company_id' => $companyId,
                'is_active' => $request->boolean('is_active', true),
            ]);

            $this->saveAttributeValues($product, $request);

            if ($productControls['allow_custom_products']) {
                app(SuperAdminStudioService::class)->saveEntityFieldValues(
                    $companyId,
                    'products',
                    $product->id,
                    $request->input('custom_fields', []),
                );
            }

            return $product;
        });

        // Phase 28.2 — advisory metering only.
        app(UsageMeterService::class)->increment($companyId, UsageMeterService::METRIC_PRODUCTS);

        return redirect()->route('masters.products.index')
            ->with('success', 'Product "'.$product->name.'" created.');
    }

    public function edit(Product $product): View|RedirectResponse
    {
        $this->denyUnlessInScope($product);

        $productControls = app(SuperAdminControlResolver::class)->productControlsFor($product->company_id);
        if (! $productControls['allow_company_edit']) {
            return redirect()->route('masters.products.index')
                ->with('error', 'Product editing is currently disabled by Platform Support.');
        }

        $inactiveValues = $product->attributeValues()
            ->with('attribute')
            ->whereHas('attribute', fn ($query) => $query->where('is_active', false))
            ->get();

        return view('masters.products.edit', $this->formData($product) + [
            'variants' => $product->variants()->orderBy('sku')->get(),
            'variantAxes' => app(VariantEngine::class)->axes($product),
            'inactiveValues' => $inactiveValues,
            'productControls' => $productControls,
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $this->denyUnlessInScope($product);

        $productControls = app(SuperAdminControlResolver::class)->productControlsFor($product->company_id);
        if (! $productControls['allow_company_edit']) {
            return redirect()->route('masters.products.index')
                ->with('error', 'Product editing is currently disabled by Platform Support.');
        }

        DB::transaction(function () use ($request, $product, $productControls): void {
            $product->update($request->validated() + [
                'is_active' => $request->boolean('is_active', $product->is_active),
            ]);

            $this->saveAttributeValues($product, $request);

            if ($productControls['allow_custom_products']) {
                app(SuperAdminStudioService::class)->saveEntityFieldValues(
                    $product->company_id,
                    'products',
                    $product->id,
                    $request->input('custom_fields', []),
                );
            }
        });

        return redirect()->route('masters.products.index')
            ->with('success', 'Product updated.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->denyUnlessInScope($product);

        $productControls = app(SuperAdminControlResolver::class)->productControlsFor($product->company_id);
        if (! $productControls['allow_company_delete']) {
            return back()->with('error', 'Product deletion is currently disabled by Platform Support.');
        }

        if ($product->hasVariants()) {
            return back()->with('error', 'This product already has variants — deactivate it instead of deleting.');
        }

        $usedInPurchaseOrders = PurchaseOrderItem::where('product_id', $product->id)->count();
        $usedInGoodsReceipts = GoodsReceiptItem::where('product_id', $product->id)->count();
        $usedInStockBalances = StockBalance::where('product_id', $product->id)->count();
        $usedInStockMovements = StockMovement::where('product_id', $product->id)->count();
        $usedInFormulasAndBom = Formula::where('product_id', $product->id)->count()
            + BomHeader::where('product_id', $product->id)->count()
            + BomItem::where('component_product_id', $product->id)->count()
            + BomItemSubstitution::where('substitute_product_id', $product->id)->count();
        $usedInSales = SalesOrderItem::where('product_id', $product->id)->count()
            + DispatchItem::where('product_id', $product->id)->count();

        if ($usedInPurchaseOrders > 0 || $usedInGoodsReceipts > 0 || $usedInStockBalances > 0 || $usedInStockMovements > 0 || $usedInFormulasAndBom > 0 || $usedInSales > 0) {
            return back()->with('error', 'This product is referenced by purchase orders, goods receipts, stock history, formulas, BOMs, or sales records — deactivate it instead of deleting.');
        }

        $product->delete();

        return redirect()->route('masters.products.index')
            ->with('success', 'Product deleted.');
    }

    /** Regenerate the variant set from the current axes (task 2.4 engine). */
    public function syncVariants(Product $product): RedirectResponse
    {
        $this->denyUnlessInScope($product);

        try {
            $result = app(VariantEngine::class)->sync($product);
        } catch (VariantException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with(
            'success',
            "Variants synced: {$result->created} created, {$result->updated} updated, {$result->deactivated} deactivated "
            ."({$result->total()} combination(s)).",
        );
    }

    /** Manually create one variant for this product (doc §5.5). */
    public function storeVariant(ProductVariantRequest $request, Product $product): RedirectResponse
    {
        $this->denyUnlessInScope($product);

        $engine = app(VariantEngine::class);
        $axes = $engine->axes($product);
        $data = $request->validated();

        if ($axes->isNotEmpty()) {
            $combination = [];
            $values = [];

            foreach ($axes as $axis) {
                $value = (string) $request->input("axes.{$axis->id}");
                $combination[$axis->id] = ['code' => $axis->code, 'value' => $value];
                $values[] = $value;
            }

            $comboHash = $engine->hash($combination);
            $defaultName = $product->name.' — '.implode(' / ', $values);
        } else {
            $variantName = trim((string) $data['name']);
            $combination = ['manual' => ['code' => 'MANUAL', 'value' => $variantName]];
            $comboHash = sha1('manual|'.mb_strtolower($variantName));
            $defaultName = $variantName;
        }

        $variant = $product->variants()->create([
            'company_id' => $product->company_id,
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?? null,
            'name' => filled($data['name'] ?? null) ? $data['name'] : $defaultName,
            'description' => $data['description'] ?? null,
            'combination' => $combination,
            'combo_hash' => $comboHash,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Variant "'.$variant->sku.'" added.');
    }

    /** Inline update for an existing variant (SKU, barcode, name, active status). */
    public function updateVariant(ProductVariantRequest $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        $this->denyUnlessInScope($product);
        abort_unless($variant->product_id === $product->id, 404);

        $data = $request->validated();

        $variant->update([
            'sku' => $data['sku'],
            'barcode' => $data['barcode'] ?? null,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active', $variant->is_active),
        ]);

        return back()->with('success', 'Variant "'.$variant->sku.'" updated.');
    }

    /**
     * Shared data for create/edit: the pickers and the typed attribute fields.
     *
     * @return array<string, mixed>
     */
    private function formData(?Product $product = null): array
    {
        $companyId = $this->scope()->id();

        return [
            'product' => $product,
            'productTypes' => ProductType::query()->forCompany($companyId)->orderBy('name')->get(),
            'categories' => Category::query()->forCompany($companyId)->with('productType')->orderBy('name')->get(),
            'categoryPaths' => Category::pathMapForCompany($companyId),
            'attributes' => ProductAttribute::query()
                ->forCompany($companyId)
                ->active()
                ->with('options')
                ->orderBy('name')
                ->get(),
            'values' => $product === null
                ? collect()
                : $product->attributeValues()->get()->keyBy('product_attribute_id'),
            'godowns' => Godown::query()
                ->forCompany($companyId)
                ->where('is_active', true)
                ->with(['locations' => fn ($query) => $query->where('is_active', true)->orderBy('code')])
                ->orderBy('code')
                ->get(),
        ];
    }

    /** Validate + persist the typed attribute answers (task 2.3 service). */
    private function saveAttributeValues(Product $product, Request $request): void
    {
        $input = (array) $request->input('attributes', []);

        $result = app(TypedAttributeValidator::class)->validate($product, $input);

        if ($result->fails()) {
            throw ValidationException::withMessages(
                collect($result->errors())
                    ->mapWithKeys(fn (string $message, string $code) => ['attributes.'.$code => $message])
                    ->all(),
            );
        }

        foreach ($result->normalized() as $attributeId => $payload) {
            ProductAttributeValue::updateOrCreate(
                ['product_id' => $product->id, 'product_attribute_id' => $attributeId],
                [
                    'company_id' => $product->company_id,
                    'value' => $payload['value'],
                    'value_num' => $payload['value_num'],
                ],
            );
        }

        // Only prune blanked ACTIVE attributes; historical values for deactivated
        // attributes stay intact on the product.
        $activeIds = ProductAttribute::query()
            ->where('company_id', $product->company_id)
            ->active()
            ->pluck('id')
            ->all();

        $idsToPrune = array_diff($activeIds, array_keys($result->normalized()));

        if ($idsToPrune !== []) {
            ProductAttributeValue::query()
                ->where('product_id', $product->id)
                ->whereIn('product_attribute_id', $idsToPrune)
                ->delete();
        }
    }

    /**
     * Filter the product list by any active `is_filterable` attribute values.
     *
     * @param  EloquentCollection<int, ProductAttribute>  $filterableAttributes
     * @param  array<string, mixed>  $attrFilters
     */
    private function applyAttributeFilters(Builder $query, EloquentCollection $filterableAttributes, array $attrFilters): void
    {
        foreach ($filterableAttributes as $attribute) {
            $raw = $attrFilters[$attribute->code] ?? null;

            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }

            $term = trim((string) $raw);

            $query->whereHas('attributeValues', function (Builder $sub) use ($attribute, $term): void {
                $sub->where('product_attribute_id', $attribute->id);

                if ($attribute->isNumeric()) {
                    if (! is_numeric($term)) {
                        $sub->whereRaw('1 = 0');

                        return;
                    }

                    $sub->where('value_num', (float) $term);

                    return;
                }

                if ($attribute->data_type === 'bool') {
                    $bool = filter_var($term, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    $sub->where('value', $bool === null ? '__invalid__' : ($bool ? '1' : '0'));

                    return;
                }

                if ($attribute->data_type === 'multiselect') {
                    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], json_encode($term, JSON_THROW_ON_ERROR));
                    $sub->where('value', 'like', '%'.$escaped.'%');

                    return;
                }

                if ($attribute->data_type === 'text') {
                    $sub->where('value', 'like', '%'.$term.'%');

                    return;
                }

                $sub->where('value', $term);
            });
        }
    }

    private function denyUnlessInScope(Product $product): void
    {
        abort_unless($product->company_id === $this->scope()->id(), 403, 'This product belongs to another company.');
    }
}
