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

namespace App\Support\Bom;

use App\Models\BomHeader;
use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Models\BomItemSubstitution;
use App\Models\BomVersion;
use App\Models\Formula;
use App\Models\FormulaVersion;
use App\Models\Product;
use App\Models\User;
use App\Support\Formula\FormulaException;
use App\Support\Formula\FormulaService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class BomService
{
    public const MAX_DEPTH = 15;

    public function __construct(
        private readonly FormulaService $formulaService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws BomException
     */
    public function createBom(array $data, User $actor): BomHeader
    {
        return DB::transaction(function () use ($data, $actor): BomHeader {
            $companyId = (int) ($data['company_id'] ?? $actor->company_id);

            $header = BomHeader::create([
                'company_id' => $companyId,
                'branch_id' => $data['branch_id'] ?? null,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'product_id' => (int) $data['product_id'],
                'product_variant_id' => ! empty($data['product_variant_id']) ? (int) $data['product_variant_id'] : null,
                'description' => $data['description'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'created_by' => $actor->id,
            ]);

            $version = BomVersion::create([
                'company_id' => $companyId,
                'bom_header_id' => $header->id,
                'version_no' => 1,
                'status' => BomVersion::STATUS_DRAFT,
                'base_quantity' => (float) ($data['base_quantity'] ?? 1),
                'yield_unit_id' => (int) $data['yield_unit_id'],
                'effective_from' => $data['effective_from'] ?? null,
                'effective_to' => $data['effective_to'] ?? null,
                'change_notes' => $data['change_notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            if ((float) $version->base_quantity <= 0) {
                throw new BomException('BOM base quantity must be greater than zero.');
            }

            if ($version->effective_from !== null && $version->effective_to !== null && $version->effective_from->gt($version->effective_to)) {
                throw new BomException('Effective from date must be on or before effective to date.');
            }

            if (! empty($data['items']) && is_array($data['items'])) {
                $this->syncItemsInternal($version, $data['items']);
                $this->assertNoCycles($version->fresh(['header.product', 'items.componentProduct']));
            }

            return $header->fresh(['product', 'variant', 'versions.yieldUnit', 'versions.items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws BomException
     */
    public function updateVersion(BomVersion $version, array $data, User $actor): BomVersion
    {
        return DB::transaction(function () use ($version, $data): BomVersion {
            $locked = BomVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();
            $this->assertDraft($locked);

            $baseQty = array_key_exists('base_quantity', $data) ? (float) $data['base_quantity'] : (float) $locked->base_quantity;

            if ($baseQty <= 0) {
                throw new BomException('BOM base quantity must be greater than zero.');
            }

            $effFrom = array_key_exists('effective_from', $data) ? $data['effective_from'] : $locked->effective_from?->toDateString();
            $effTo = array_key_exists('effective_to', $data) ? $data['effective_to'] : $locked->effective_to?->toDateString();

            if ($effFrom !== null && $effTo !== null && Carbon::parse($effFrom)->gt(Carbon::parse($effTo))) {
                throw new BomException('Effective from date must be on or before effective to date.');
            }

            $locked->update([
                'base_quantity' => $baseQty,
                'yield_unit_id' => array_key_exists('yield_unit_id', $data) ? (int) $data['yield_unit_id'] : $locked->yield_unit_id,
                'effective_from' => $effFrom,
                'effective_to' => $effTo,
                'change_notes' => array_key_exists('change_notes', $data) ? $data['change_notes'] : $locked->change_notes,
            ]);

            if (array_key_exists('items', $data) && is_array($data['items'])) {
                $this->syncItemsInternal($locked, $data['items']);
            }

            $fresh = $locked->fresh([
                'header.product',
                'yieldUnit',
                'items.componentProduct',
                'items.componentVariant',
                'items.formula',
                'items.formulaVersion',
                'items.unit',
                'items.formulaMappings',
                'items.substitutions',
            ]);

            $this->assertNoCycles($fresh);

            return $fresh;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     *
     * @throws BomException
     */
    public function syncItems(BomVersion $version, array $items): BomVersion
    {
        return $this->updateVersion($version, ['items' => $items], auth()->user() ?? new User);
    }

    /**
     * Clone an existing BOM version into a new draft revision.
     * Locks parent BomHeader to prevent concurrent version number races.
     *
     * @throws BomException
     */
    public function createNewVersion(BomHeader $header, User $actor, ?BomVersion $sourceVersion = null): BomVersion
    {
        return DB::transaction(function () use ($header, $actor, $sourceVersion): BomVersion {
            $lockedHeader = BomHeader::query()->whereKey($header->id)->lockForUpdate()->firstOrFail();

            $template = $sourceVersion !== null
                ? BomVersion::query()
                    ->where('bom_header_id', $lockedHeader->id)
                    ->whereKey($sourceVersion->id)
                    ->with(['items.formulaMappings', 'items.substitutions'])
                    ->firstOrFail()
                : BomVersion::query()
                    ->where('bom_header_id', $lockedHeader->id)
                    ->orderByDesc('version_no')
                    ->with(['items.formulaMappings', 'items.substitutions'])
                    ->firstOrFail();

            $nextVersionNo = ((int) BomVersion::query()
                ->where('bom_header_id', $lockedHeader->id)
                ->max('version_no')) + 1;

            $draft = BomVersion::create([
                'company_id' => $lockedHeader->company_id,
                'bom_header_id' => $lockedHeader->id,
                'version_no' => $nextVersionNo,
                'status' => BomVersion::STATUS_DRAFT,
                'base_quantity' => $template->base_quantity,
                'yield_unit_id' => $template->yield_unit_id,
                'effective_from' => null,
                'effective_to' => null,
                'change_notes' => "Cloned from v{$template->version_no}",
                'created_by' => $actor->id,
            ]);

            foreach ($template->items as $item) {
                $newItem = BomItem::create([
                    'company_id' => $lockedHeader->company_id,
                    'bom_version_id' => $draft->id,
                    'sort_order' => $item->sort_order,
                    'component_product_id' => $item->component_product_id,
                    'component_variant_id' => $item->component_variant_id,
                    'quantity_mode' => $item->quantity_mode,
                    'fixed_quantity' => $item->fixed_quantity,
                    'formula_id' => $item->formula_id,
                    'formula_version_id' => $item->formula_version_id,
                    'unit_id' => $item->unit_id,
                    'wastage_pct' => $item->wastage_pct,
                    'stage_hint' => $item->stage_hint,
                    'is_optional' => $item->is_optional,
                    'notes' => $item->notes,
                ]);

                foreach ($item->formulaMappings as $mapping) {
                    BomItemFormulaMapping::create([
                        'company_id' => $lockedHeader->company_id,
                        'bom_item_id' => $newItem->id,
                        'variable_code' => $mapping->variable_code,
                        'source_type' => $mapping->source_type,
                        'source_attribute_id' => $mapping->source_attribute_id,
                        'constant_value' => $mapping->constant_value,
                        'unit_id' => $mapping->unit_id,
                    ]);
                }

                foreach ($item->substitutions as $sub) {
                    BomItemSubstitution::create([
                        'company_id' => $lockedHeader->company_id,
                        'bom_item_id' => $newItem->id,
                        'substitute_product_id' => $sub->substitute_product_id,
                        'substitute_variant_id' => $sub->substitute_variant_id,
                        'priority' => $sub->priority,
                        'conversion_factor' => $sub->conversion_factor,
                        'unit_id' => $sub->unit_id,
                        'is_active' => $sub->is_active,
                        'notes' => $sub->notes,
                    ]);
                }
            }

            return $draft->fresh(['header', 'yieldUnit', 'items.formulaMappings', 'items.substitutions']);
        });
    }

    /**
     * @throws BomException
     */
    public function approve(
        BomVersion $version,
        User $actor,
        ?string $effectiveFrom = null,
        ?string $effectiveTo = null,
    ): BomVersion {
        return DB::transaction(function () use ($version, $actor, $effectiveFrom, $effectiveTo): BomVersion {
            $locked = BomVersion::query()
                ->whereKey($version->id)
                ->with(['header.product', 'items.componentProduct', 'items.formula', 'items.formulaVersion'])
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertDraft($locked);

            if ($locked->items->isEmpty()) {
                throw new BomException('Cannot approve a BOM version with no component items.');
            }

            $fromDate = $effectiveFrom !== null
                ? Carbon::parse($effectiveFrom)->startOfDay()
                : ($locked->effective_from?->copy()->startOfDay() ?? now()->startOfDay());

            $toDate = $effectiveTo !== null
                ? Carbon::parse($effectiveTo)->startOfDay()
                : $locked->effective_to?->copy()->startOfDay();

            if ($toDate !== null && $fromDate->gt($toDate)) {
                throw new BomException('Effective from date must be on or before effective to date.');
            }

            // No overlapping effective windows among approved versions of the same BOM header
            $otherApproved = BomVersion::query()
                ->where('bom_header_id', $locked->bom_header_id)
                ->where('id', '!=', $locked->id)
                ->where('status', BomVersion::STATUS_APPROVED)
                ->lockForUpdate()
                ->get();

            foreach ($otherApproved as $existing) {
                if ($this->windowsOverlap($fromDate, $toDate, $existing->effective_from, $existing->effective_to)) {
                    throw new BomException(
                        "Effective window overlaps with approved BOM version v{$existing->version_no}.",
                    );
                }
            }

            $this->assertNoCycles($locked);

            // Validate formula links on formula-mode items
            foreach ($locked->items as $item) {
                if ($item->quantity_mode !== BomItem::MODE_FORMULA) {
                    continue;
                }

                if ($item->formula_id === null || $item->formula === null) {
                    throw new BomException('Formula-linked BOM item is missing a formula reference.');
                }

                if ($item->formula->company_id !== $locked->company_id) {
                    throw new BomException('Formula-linked BOM item references a foreign-company formula.');
                }

                if ($item->formula_version_id !== null) {
                    $pinned = $item->formulaVersion;

                    if ($pinned === null || $pinned->formula_id !== $item->formula_id) {
                        throw new BomException(
                            "Pinned formula version on BOM item does not belong to formula '{$item->formula->code}'.",
                        );
                    }

                    try {
                        $this->formulaService->assertVersionEffectiveOn($pinned, $fromDate);
                    } catch (FormulaException $e) {
                        throw new BomException($e->getMessage());
                    }
                } else {
                    try {
                        $this->formulaService->resolveActiveVersion($item->formula, $fromDate);
                    } catch (FormulaException $e) {
                        throw new BomException($e->getMessage());
                    }
                }
            }

            $locked->update([
                'status' => BomVersion::STATUS_APPROVED,
                'effective_from' => $fromDate->toDateString(),
                'effective_to' => $toDate?->toDateString(),
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            return $locked->fresh(['header', 'yieldUnit', 'items.formulaMappings', 'items.substitutions']);
        });
    }

    /**
     * @throws BomException
     */
    public function retire(BomVersion $version, User $actor): BomVersion
    {
        return DB::transaction(function () use ($version, $actor): BomVersion {
            $locked = BomVersion::query()->whereKey($version->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== BomVersion::STATUS_APPROVED) {
                throw new BomException('Only approved BOM versions can be retired.');
            }

            $locked->update([
                'status' => BomVersion::STATUS_RETIRED,
                'retired_by' => $actor->id,
                'retired_at' => now(),
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Variant-specific BomHeader takes precedence over product-level BomHeader.
     *
     * @throws BomException
     */
    public function resolveVersionForProduct(
        int $companyId,
        int $productId,
        ?int $productVariantId = null,
        ?CarbonInterface $asOf = null,
    ): BomVersion {
        $asOfDate = $asOf ?? now();
        $found = $this->findActiveVersionForProduct($companyId, $productId, $productVariantId, $asOfDate);

        if ($found === null) {
            throw new BomException(
                "No approved active BOM version found for product #{$productId} as of {$asOfDate->toDateString()}.",
            );
        }

        return $found;
    }

    public function findActiveVersionForProduct(
        int $companyId,
        int $productId,
        ?int $productVariantId = null,
        ?CarbonInterface $asOf = null,
    ): ?BomVersion {
        $date = ($asOf ?? now())->toDateString();

        $headerIds = [];

        if ($productVariantId !== null) {
            $headerIds = BomHeader::query()
                ->where('company_id', $companyId)
                ->where('product_id', $productId)
                ->where('product_variant_id', $productVariantId)
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            if ($headerIds !== []) {
                $variantVersion = $this->queryActiveVersionForHeaders($companyId, $headerIds, $date);

                if ($variantVersion !== null) {
                    return $variantVersion;
                }
            }
        }

        $productHeaderIds = BomHeader::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->whereNull('product_variant_id')
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if ($productHeaderIds === []) {
            return null;
        }

        return $this->queryActiveVersionForHeaders($companyId, $productHeaderIds, $date);
    }

    /**
     * @param  array<int, string>  $stack
     * @param  array<int, string>  $pathNames
     *
     * @throws BomException
     */
    public function assertNoCycles(BomVersion $version, array $stack = [], array $pathNames = []): void
    {
        $version->loadMissing(['header.product', 'items.componentProduct']);
        $header = $version->header;

        if ($header === null) {
            return;
        }

        $rootKey = $this->nodeKey($header->product_id, $header->product_variant_id);
        $rootName = $header->product?->code ?? "Product#{$header->product_id}";

        if ($stack === []) {
            $stack = [$rootKey];
            $pathNames = [$rootName];
        }

        $this->walkItemsForCycles($version, $stack, $pathNames, 1);
    }

    /**
     * @param  array<int, string>  $stack
     * @param  array<int, string>  $pathNames
     */
    private function walkItemsForCycles(BomVersion $version, array $stack, array $pathNames, int $depth): void
    {
        if ($depth > self::MAX_DEPTH) {
            throw new BomException(
                'BOM nesting depth exceeds maximum of '.self::MAX_DEPTH.' levels.',
            );
        }

        $version->loadMissing(['header.product', 'items.componentProduct']);

        foreach ($version->items as $item) {
            $compKey = $this->nodeKey($item->component_product_id, $item->component_variant_id);
            $compName = $item->componentProduct?->code ?? "Product#{$item->component_product_id}";

            if (in_array($compKey, $stack, true)) {
                throw new BomException(
                    'Cyclic BOM detected: '.implode(' → ', [...$pathNames, $compName]),
                );
            }

            $subVersion = $this->findVersionForCycleCheck(
                $version->company_id,
                $item->component_product_id,
                $item->component_variant_id,
            );

            if ($subVersion === null) {
                continue;
            }

            $subHeaderKey = $this->nodeKey(
                $subVersion->header->product_id,
                $subVersion->header->product_variant_id,
            );

            if ($subVersion->id === $version->id || in_array($subHeaderKey, $stack, true)) {
                throw new BomException(
                    'Cyclic BOM detected: '.implode(' → ', [...$pathNames, $compName]),
                );
            }

            $nextStack = $stack;
            $nextStack[] = $compKey;

            if ($subHeaderKey !== $compKey) {
                $nextStack[] = $subHeaderKey;
            }

            $this->walkItemsForCycles(
                $subVersion,
                $nextStack,
                [...$pathNames, $compName],
                $depth + 1,
            );
        }
    }

    private function findVersionForCycleCheck(int $companyId, int $productId, ?int $variantId): ?BomVersion
    {
        if ($variantId !== null) {
            $variantHeaderIds = BomHeader::query()
                ->where('company_id', $companyId)
                ->where('product_id', $productId)
                ->where('product_variant_id', $variantId)
                ->where('is_active', true)
                ->pluck('id')
                ->all();

            if ($variantHeaderIds !== []) {
                $variantVer = BomVersion::query()
                    ->whereIn('bom_header_id', $variantHeaderIds)
                    ->where('status', BomVersion::STATUS_APPROVED)
                    ->orderByDesc('version_no')
                    ->with(['header.product', 'items.componentProduct'])
                    ->first();

                if ($variantVer !== null) {
                    return $variantVer;
                }
            }
        }

        $productHeaderIds = BomHeader::query()
            ->where('company_id', $companyId)
            ->where('product_id', $productId)
            ->whereNull('product_variant_id')
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        if ($productHeaderIds === []) {
            return null;
        }

        return BomVersion::query()
            ->whereIn('bom_header_id', $productHeaderIds)
            ->where('status', BomVersion::STATUS_APPROVED)
            ->orderByDesc('version_no')
            ->with(['header.product', 'items.componentProduct'])
            ->first();
    }

    /**
     * @param  array<int, int>  $headerIds
     */
    private function queryActiveVersionForHeaders(int $companyId, array $headerIds, string $date): ?BomVersion
    {
        return BomVersion::query()
            ->where('company_id', $companyId)
            ->whereIn('bom_header_id', $headerIds)
            ->where('status', BomVersion::STATUS_APPROVED)
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(function ($q) use ($date): void {
                $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
            })
            ->orderByDesc('version_no')
            ->first();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItemsInternal(BomVersion $version, array $items): void
    {
        $version->items()->delete();

        foreach (array_values($items) as $index => $itemData) {
            $mode = (string) ($itemData['quantity_mode'] ?? BomItem::MODE_FIXED);

            if (! in_array($mode, BomItem::MODES, true)) {
                throw new BomException("Unsupported BOM item quantity mode '{$mode}'.");
            }

            $compProductId = (int) ($itemData['component_product_id'] ?? 0);
            $compProduct = Product::query()->where('company_id', $version->company_id)->find($compProductId);

            if ($compProduct === null) {
                throw new BomException("Component product #{$compProductId} does not belong to this company.");
            }

            $fixedQty = isset($itemData['fixed_quantity']) && $itemData['fixed_quantity'] !== ''
                ? (float) $itemData['fixed_quantity']
                : null;
            $formulaId = ! empty($itemData['formula_id']) ? (int) $itemData['formula_id'] : null;
            $formulaVersionId = ! empty($itemData['formula_version_id']) ? (int) $itemData['formula_version_id'] : null;

            if ($mode === BomItem::MODE_FIXED) {
                if ($fixedQty === null || $fixedQty <= 0) {
                    throw new BomException('Fixed-quantity BOM item must specify a positive fixed_quantity.');
                }

                $formulaId = null;
                $formulaVersionId = null;
            } else {
                if ($formulaId === null) {
                    throw new BomException('Formula-mode BOM item must specify a formula.');
                }

                $formula = Formula::query()->where('company_id', $version->company_id)->find($formulaId);

                if ($formula === null) {
                    throw new BomException("Formula #{$formulaId} does not belong to this company.");
                }

                if ($formulaVersionId !== null) {
                    $pinned = FormulaVersion::query()
                        ->where('company_id', $version->company_id)
                        ->where('formula_id', $formula->id)
                        ->find($formulaVersionId);

                    if ($pinned === null) {
                        throw new BomException(
                            "Formula version #{$formulaVersionId} does not belong to formula '{$formula->code}'.",
                        );
                    }
                }

                $fixedQty = null;
            }

            $wastagePct = (float) ($itemData['wastage_pct'] ?? 0);

            if ($wastagePct < 0 || $wastagePct > 1000) {
                throw new BomException('BOM item wastage percentage must be between 0 and 1000.');
            }

            $bomItem = BomItem::create([
                'company_id' => $version->company_id,
                'bom_version_id' => $version->id,
                'sort_order' => (int) ($itemData['sort_order'] ?? ($index + 1) * 10),
                'component_product_id' => $compProductId,
                'component_variant_id' => ! empty($itemData['component_variant_id']) ? (int) $itemData['component_variant_id'] : null,
                'quantity_mode' => $mode,
                'fixed_quantity' => $fixedQty,
                'formula_id' => $formulaId,
                'formula_version_id' => $formulaVersionId,
                'unit_id' => (int) $itemData['unit_id'],
                'wastage_pct' => $wastagePct,
                'stage_hint' => isset($itemData['stage_hint']) && $itemData['stage_hint'] !== '' ? trim((string) $itemData['stage_hint']) : null,
                'is_optional' => (bool) ($itemData['is_optional'] ?? false),
                'notes' => $itemData['notes'] ?? null,
            ]);

            if (! empty($itemData['formula_mappings']) && is_array($itemData['formula_mappings'])) {
                $seenVars = [];

                foreach ($itemData['formula_mappings'] as $mappingData) {
                    $varCode = trim((string) ($mappingData['variable_code'] ?? ''));

                    if ($varCode === '') {
                        throw new BomException('Formula mapping variable_code is required.');
                    }

                    if (in_array($varCode, $seenVars, true)) {
                        throw new BomException("Duplicate formula mapping for variable '{$varCode}'.");
                    }

                    $seenVars[] = $varCode;

                    $sourceType = (string) ($mappingData['source_type'] ?? '');

                    if (! in_array($sourceType, BomItemFormulaMapping::SOURCES, true)) {
                        throw new BomException("Invalid formula mapping source_type '{$sourceType}'.");
                    }

                    BomItemFormulaMapping::create([
                        'company_id' => $version->company_id,
                        'bom_item_id' => $bomItem->id,
                        'variable_code' => $varCode,
                        'source_type' => $sourceType,
                        'source_attribute_id' => ! empty($mappingData['source_attribute_id']) ? (int) $mappingData['source_attribute_id'] : null,
                        'constant_value' => isset($mappingData['constant_value']) && $mappingData['constant_value'] !== '' ? (string) $mappingData['constant_value'] : null,
                        'unit_id' => ! empty($mappingData['unit_id']) ? (int) $mappingData['unit_id'] : null,
                    ]);
                }
            }

            if (! empty($itemData['substitutions']) && is_array($itemData['substitutions'])) {
                $seenSubs = [];

                foreach ($itemData['substitutions'] as $subIndex => $subData) {
                    $subProductId = (int) ($subData['substitute_product_id'] ?? 0);
                    $subVariantId = ! empty($subData['substitute_variant_id']) ? (int) $subData['substitute_variant_id'] : null;
                    $subKey = $this->nodeKey($subProductId, $subVariantId);

                    if (in_array($subKey, $seenSubs, true)) {
                        throw new BomException(
                            "Duplicate substitution for product #{$subProductId} on the same BOM item.",
                        );
                    }

                    $seenSubs[] = $subKey;

                    $subProduct = Product::query()->where('company_id', $version->company_id)->find($subProductId);

                    if ($subProduct === null) {
                        throw new BomException("Substitute product #{$subProductId} does not belong to this company.");
                    }

                    $factor = (float) ($subData['conversion_factor'] ?? 1);

                    if ($factor <= 0) {
                        throw new BomException('Substitution conversion factor must be greater than zero.');
                    }

                    BomItemSubstitution::create([
                        'company_id' => $version->company_id,
                        'bom_item_id' => $bomItem->id,
                        'substitute_product_id' => $subProductId,
                        'substitute_variant_id' => $subVariantId,
                        'priority' => (int) ($subData['priority'] ?? ($subIndex + 1)),
                        'conversion_factor' => $factor,
                        'unit_id' => (int) $subData['unit_id'],
                        'is_active' => array_key_exists('is_active', $subData) ? (bool) $subData['is_active'] : true,
                        'notes' => $subData['notes'] ?? null,
                    ]);
                }
            }
        }
    }

    private function assertDraft(BomVersion $version): void
    {
        if ($version->status !== BomVersion::STATUS_DRAFT) {
            throw new BomException(
                "BOM version v{$version->version_no} is '{$version->status}' and cannot be modified. Create a new draft version instead.",
            );
        }
    }

    private function windowsOverlap(
        ?CarbonInterface $aStart,
        ?CarbonInterface $aEnd,
        ?CarbonInterface $bStart,
        ?CarbonInterface $bEnd,
    ): bool {
        $startA = $aStart?->copy()->startOfDay() ?? Carbon::create(1900, 1, 1);
        $endA = $aEnd?->copy()->endOfDay() ?? Carbon::create(9999, 12, 31);
        $startB = $bStart?->copy()->startOfDay() ?? Carbon::create(1900, 1, 1);
        $endB = $bEnd?->copy()->endOfDay() ?? Carbon::create(9999, 12, 31);

        return $startA->lte($endB) && $startB->lte($endA);
    }

    public function nodeKey(int $productId, ?int $variantId): string
    {
        return $productId.':'.($variantId ?? 0);
    }
}
