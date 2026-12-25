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

use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Models\BomVersion;
use App\Models\FormulaVersion;
use App\Models\Product;
use App\Models\ProductAttributeValue;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Formula\FormulaEngine;
use App\Support\Formula\FormulaEvaluationResult;
use App\Support\Formula\FormulaException;
use App\Support\Formula\FormulaService;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;
use Carbon\CarbonInterface;

class BomExplosionService
{
    public function __construct(
        private readonly BomService $bomService,
        private readonly FormulaService $formulaService,
        private readonly FormulaEngine $formulaEngine,
        private readonly UnitConverter $unitConverter,
    ) {}

    /**
     * @throws BomException
     */
    public function explode(
        BomVersion $version,
        float $targetQty,
        Unit|int|string|null $targetUnit = null,
        ?CarbonInterface $asOf = null,
        bool $persistSnapshots = false,
        ?User $actor = null,
        ?string $contextType = null,
        ?int $contextId = null,
        bool $allowDraftPreview = false,
    ): BomExplosionResult {
        if ($targetQty <= 0) {
            throw new BomException('Target quantity must be greater than zero.');
        }

        $asOfDate = $asOf ?? now();
        $version->loadMissing(['header.product', 'header.variant', 'yieldUnit']);

        if ($version->header === null) {
            throw new BomException('BOM version has no parent header.');
        }

        if (! $allowDraftPreview) {
            $this->assertEffectiveBomVersion($version, $asOfDate);
        }

        $yieldUnit = $version->yieldUnit;
        $convertedTargetQty = $this->convertQuantity(
            $targetQty,
            $targetUnit ?? $yieldUnit,
            $yieldUnit,
            $version->header->product,
        );

        $rootKey = $this->bomService->nodeKey(
            $version->header->product_id,
            $version->header->product_variant_id,
        );
        $rootName = $version->header->product?->code ?? "Product#{$version->header->product_id}";

        $leaves = [];
        $snapshotIds = [];

        $tree = $this->explodeLevel(
            version: $version,
            convertedTargetQty: $convertedTargetQty,
            asOf: $asOfDate,
            persistSnapshots: $persistSnapshots,
            actor: $actor,
            contextType: $contextType ?? 'bom_explosion',
            contextId: $contextId,
            allowDraftPreview: $allowDraftPreview,
            stack: [$rootKey],
            pathNames: [$rootName],
            depth: 1,
            leaves: $leaves,
            snapshotIds: $snapshotIds,
        );

        return new BomExplosionResult(
            bomHeaderId: $version->bom_header_id,
            bomVersionId: $version->id,
            versionNo: (int) $version->version_no,
            productId: $version->header->product_id,
            productVariantId: $version->header->product_variant_id,
            productCode: $rootName,
            productName: $version->header->product?->name ?? $rootName,
            targetQuantity: $convertedTargetQty,
            yieldUnitId: $yieldUnit->id,
            yieldUnitCode: $yieldUnit->code,
            asOf: $asOfDate->toDateString(),
            tree: $tree,
            consolidatedLeaves: array_values($leaves),
            snapshotIds: $snapshotIds,
        );
    }

    /**
     * @param  array<int, string>  $stack
     * @param  array<int, string>  $pathNames
     * @param  array<string, array<string, mixed>>  $leaves
     * @param  array<int, int>  $snapshotIds
     * @return array<int, array<string, mixed>>
     */
    private function explodeLevel(
        BomVersion $version,
        float $convertedTargetQty,
        CarbonInterface $asOf,
        bool $persistSnapshots,
        ?User $actor,
        string $contextType,
        ?int $contextId,
        bool $allowDraftPreview,
        array $stack,
        array $pathNames,
        int $depth,
        array &$leaves,
        array &$snapshotIds,
    ): array {
        if ($depth > BomService::MAX_DEPTH) {
            throw new BomException(
                'BOM explosion exceeded maximum nesting depth of '.BomService::MAX_DEPTH.' levels.',
            );
        }

        $version->loadMissing([
            'header.product',
            'header.variant',
            'yieldUnit',
            'items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            'items.componentProduct',
            'items.componentVariant',
            'items.formula',
            'items.formulaVersion',
            'items.unit',
            'items.formulaMappings.sourceAttribute',
            'items.formulaMappings.unit',
            'items.substitutions' => fn ($q) => $q->where('is_active', true)->orderBy('priority')->orderBy('id'),
            'items.substitutions.substituteProduct',
            'items.substitutions.substituteVariant',
            'items.substitutions.unit',
        ]);

        $baseQty = (float) $version->base_quantity;

        if ($baseQty <= 0) {
            throw new BomException("BOM version v{$version->version_no} has an invalid base quantity.");
        }

        $scaleFactor = $convertedTargetQty / $baseQty;
        $nodes = [];

        foreach ($version->items as $item) {
            $formulaMeta = null;

            if ($item->quantity_mode === BomItem::MODE_FIXED) {
                $baseRequired = (float) $item->fixed_quantity * $scaleFactor;
                $itemWastage = $baseRequired * ((float) $item->wastage_pct / 100.0);
                $requiredQty = round($baseRequired + $itemWastage, 6);
            } else {
                [$formulaResult, $formulaVersion] = $this->evaluateItemFormula(
                    version: $version,
                    item: $item,
                    convertedTargetQty: $convertedTargetQty,
                    asOf: $asOf,
                    persistSnapshots: $persistSnapshots,
                    actor: $actor,
                    contextType: $contextType,
                    contextId: $contextId,
                    allowDraftPreview: $allowDraftPreview,
                );

                if ($formulaResult->snapshotId !== null) {
                    $snapshotIds[] = $formulaResult->snapshotId;
                }

                $baseRequired = $formulaResult->finalResult;
                $itemWastage = $baseRequired * ((float) $item->wastage_pct / 100.0);
                $requiredQty = round($baseRequired + $itemWastage, 6);

                $formulaMeta = [
                    'formula_id' => $formulaVersion->formula_id,
                    'formula_code' => $formulaVersion->formula?->code,
                    'formula_version_id' => $formulaVersion->id,
                    'formula_version_no' => $formulaVersion->version_no,
                    'expression_used' => $formulaResult->expressionUsed,
                    'matched_condition_label' => $formulaResult->matchedConditionLabel,
                    'formula_raw_result' => $formulaResult->rawResult,
                    'formula_final_result' => $formulaResult->finalResult,
                    'snapshot_id' => $formulaResult->snapshotId,
                ];
            }

            $substitutions = [];

            foreach ($item->substitutions as $sub) {
                if (! $sub->is_active) {
                    continue;
                }

                $substitutions[] = [
                    'id' => $sub->id,
                    'substitute_product_id' => $sub->substitute_product_id,
                    'substitute_product_code' => $sub->substituteProduct?->code,
                    'substitute_product_name' => $sub->substituteProduct?->name,
                    'substitute_variant_id' => $sub->substitute_variant_id,
                    'substitute_variant_sku' => $sub->substituteVariant?->sku,
                    'priority' => $sub->priority,
                    'conversion_factor' => (float) $sub->conversion_factor,
                    'required_quantity' => round($requiredQty * (float) $sub->conversion_factor, 6),
                    'unit_id' => $sub->unit_id,
                    'unit_code' => $sub->unit?->code,
                    'notes' => $sub->notes,
                ];
            }

            $compKey = $this->bomService->nodeKey($item->component_product_id, $item->component_variant_id);
            $compCode = $item->componentProduct?->code ?? "Product#{$item->component_product_id}";

            if (in_array($compKey, $stack, true)) {
                throw new BomException(
                    'Cyclic BOM detected: '.implode(' → ', [...$pathNames, $compCode]),
                );
            }

            $subBomVersion = $this->bomService->findActiveVersionForProduct(
                companyId: $version->company_id,
                productId: $item->component_product_id,
                productVariantId: $item->component_variant_id,
                asOf: $asOf,
            );

            $children = [];

            if ($subBomVersion !== null) {
                $subBomVersion->loadMissing(['header.product', 'yieldUnit']);
                $subHeaderKey = $this->bomService->nodeKey(
                    $subBomVersion->header->product_id,
                    $subBomVersion->header->product_variant_id,
                );

                if ($subBomVersion->id === $version->id || in_array($subHeaderKey, $stack, true)) {
                    throw new BomException(
                        'Cyclic BOM detected: '.implode(' → ', [...$pathNames, $compCode]),
                    );
                }

                $subTargetQty = $this->convertQuantity(
                    $requiredQty,
                    $item->unit,
                    $subBomVersion->yieldUnit,
                    $item->componentProduct,
                );

                $nextStack = $stack;
                $nextStack[] = $compKey;

                if ($subHeaderKey !== $compKey) {
                    $nextStack[] = $subHeaderKey;
                }

                $children = $this->explodeLevel(
                    version: $subBomVersion,
                    convertedTargetQty: $subTargetQty,
                    asOf: $asOf,
                    persistSnapshots: $persistSnapshots,
                    actor: $actor,
                    contextType: $contextType,
                    contextId: $contextId,
                    allowDraftPreview: false,
                    stack: $nextStack,
                    pathNames: [...$pathNames, $compCode],
                    depth: $depth + 1,
                    leaves: $leaves,
                    snapshotIds: $snapshotIds,
                );
            } else {
                $leafKey = $compKey.':'.$item->unit_id;

                if (! isset($leaves[$leafKey])) {
                    $leaves[$leafKey] = [
                        'product_id' => $item->component_product_id,
                        'product_code' => $item->componentProduct?->code,
                        'product_name' => $item->componentProduct?->name,
                        'product_variant_id' => $item->component_variant_id,
                        'variant_sku' => $item->componentVariant?->sku,
                        'unit_id' => $item->unit_id,
                        'unit_code' => $item->unit?->code,
                        'required_quantity' => 0.0,
                        'is_optional' => (bool) $item->is_optional,
                        'substitutions' => $substitutions,
                    ];
                }

                $leaves[$leafKey]['required_quantity'] = round(
                    $leaves[$leafKey]['required_quantity'] + $requiredQty,
                    6,
                );
            }

            $nodes[] = [
                'bom_item_id' => $item->id,
                'level' => $depth,
                'sort_order' => $item->sort_order,
                'component_product_id' => $item->component_product_id,
                'component_product_code' => $item->componentProduct?->code,
                'component_product_name' => $item->componentProduct?->name,
                'component_variant_id' => $item->component_variant_id,
                'component_variant_sku' => $item->componentVariant?->sku,
                'quantity_mode' => $item->quantity_mode,
                'base_required_quantity' => round($baseRequired, 6),
                'wastage_pct' => (float) $item->wastage_pct,
                'wastage_amount' => round($itemWastage, 6),
                'required_quantity' => $requiredQty,
                'unit_id' => $item->unit_id,
                'unit_code' => $item->unit?->code,
                'stage_hint' => $item->stage_hint,
                'is_optional' => (bool) $item->is_optional,
                'formula' => $formulaMeta,
                'sub_bom_version_id' => $subBomVersion?->id,
                'substitutions' => $substitutions,
                'children' => $children,
            ];
        }

        return $nodes;
    }

    /**
     * @return array{0: FormulaEvaluationResult, 1: FormulaVersion}
     */
    private function evaluateItemFormula(
        BomVersion $version,
        BomItem $item,
        float $convertedTargetQty,
        CarbonInterface $asOf,
        bool $persistSnapshots,
        ?User $actor,
        string $contextType,
        ?int $contextId,
        bool $allowDraftPreview,
    ): array {
        if ($item->formula === null) {
            throw new BomException("BOM item #{$item->id} is in formula mode without a linked formula.");
        }

        try {
            if ($item->formula_version_id !== null) {
                $formulaVersion = $item->formulaVersion;

                if ($formulaVersion === null || $formulaVersion->formula_id !== $item->formula_id) {
                    throw new BomException(
                        "Pinned formula version #{$item->formula_version_id} does not belong to formula '{$item->formula->code}'.",
                    );
                }

                if (! $allowDraftPreview) {
                    $this->formulaService->assertVersionEffectiveOn($formulaVersion, $asOf);
                }
            } else {
                $formulaVersion = $this->formulaService->resolveActiveVersion($item->formula, $asOf);
            }
        } catch (FormulaException $e) {
            throw new BomException($e->getMessage());
        }

        $formulaVersion->loadMissing('variables');
        $unitByCode = $formulaVersion->variables->keyBy('code');
        $inputs = [];

        foreach ($item->formulaMappings as $mapping) {
            $input = $this->resolveMappingInput(
                version: $version,
                item: $item,
                mapping: $mapping,
                convertedTargetQty: $convertedTargetQty,
            );

            // Only variables that declare a unit accept a unit-bearing input; the
            // engine rejects a physical unit on a dimensionless variable.
            $variable = $unitByCode->get($mapping->variable_code);

            if ($variable === null || $variable->unit_id === null) {
                $input['unit_id'] = null;
            }

            $inputs[$mapping->variable_code] = $input;
        }

        try {
            $result = $this->formulaEngine->evaluate(
                version: $formulaVersion,
                inputs: $inputs,
                product: $item->componentProduct,
                targetOutputUnit: $item->unit,
                actor: $actor,
                persistSnapshot: $persistSnapshots,
                contextType: $contextType,
                contextId: $contextId,
            );
        } catch (FormulaException $e) {
            throw new BomException(
                "Failed evaluating formula '{$item->formula->code}' for component '{$item->componentProduct?->code}': {$e->getMessage()}",
            );
        }

        return [$result, $formulaVersion];
    }

    /**
     * @return array{value: mixed, unit_id: ?int}
     */
    private function resolveMappingInput(
        BomVersion $version,
        BomItem $item,
        BomItemFormulaMapping $mapping,
        float $convertedTargetQty,
    ): array {
        return match ($mapping->source_type) {
            BomItemFormulaMapping::SOURCE_PARENT_QTY => [
                'value' => $convertedTargetQty,
                'unit_id' => $mapping->unit_id ?? $version->yield_unit_id,
            ],
            BomItemFormulaMapping::SOURCE_CONSTANT => [
                'value' => $mapping->constant_value,
                'unit_id' => $mapping->unit_id,
            ],
            BomItemFormulaMapping::SOURCE_PRODUCT_ATTR => [
                'value' => $this->resolveAttributeValue(
                    product: $version->header->product,
                    variant: $version->header->variant,
                    attributeId: $mapping->source_attribute_id,
                    variableCode: $mapping->variable_code,
                ),
                'unit_id' => $mapping->unit_id,
            ],
            BomItemFormulaMapping::SOURCE_COMPONENT_ATTR => [
                'value' => $this->resolveAttributeValue(
                    product: $item->componentProduct,
                    variant: $item->componentVariant,
                    attributeId: $mapping->source_attribute_id,
                    variableCode: $mapping->variable_code,
                ),
                'unit_id' => $mapping->unit_id,
            ],
            default => throw new BomException("Unsupported BOM formula mapping source '{$mapping->source_type}'."),
        };
    }

    private function resolveAttributeValue(
        ?Product $product,
        ?ProductVariant $variant,
        ?int $attributeId,
        string $variableCode,
    ): mixed {
        if ($product === null || $attributeId === null) {
            throw new BomException(
                "Missing product or attribute reference while resolving formula variable '{$variableCode}'.",
            );
        }

        if ($variant !== null) {
            $combination = $variant->combination ?? [];

            if (isset($combination[$attributeId]['value'])) {
                return $combination[$attributeId]['value'];
            }

            if (isset($combination[(string) $attributeId]['value'])) {
                return $combination[(string) $attributeId]['value'];
            }
        }

        $attrValue = ProductAttributeValue::query()
            ->where('product_id', $product->id)
            ->where('product_attribute_id', $attributeId)
            ->with('attribute')
            ->first();

        $decoded = $attrValue?->decodedValue();

        if ($decoded === null || $decoded === '') {
            throw new BomException(
                "Attribute #{$attributeId} has no value on product '{$product->code}' for formula variable '{$variableCode}'.",
            );
        }

        return $decoded;
    }

    private function assertEffectiveBomVersion(BomVersion $version, CarbonInterface $asOf): void
    {
        if (! $version->header?->is_active) {
            throw new BomException("BOM '{$version->header?->code}' is inactive.");
        }

        if ($version->status !== BomVersion::STATUS_APPROVED) {
            throw new BomException(
                "BOM version v{$version->version_no} is '{$version->status}' and cannot be exploded in production mode.",
            );
        }

        $date = $asOf->toDateString();

        if ($version->effective_from !== null && $version->effective_from->toDateString() > $date) {
            throw new BomException(
                "BOM version v{$version->version_no} is not yet effective until {$version->effective_from->toDateString()}.",
            );
        }

        if ($version->effective_to !== null && $version->effective_to->toDateString() < $date) {
            throw new BomException(
                "BOM version v{$version->version_no} expired on {$version->effective_to->toDateString()}.",
            );
        }
    }

    private function convertQuantity(
        float $quantity,
        Unit|int|string $from,
        Unit|int|string $to,
        ?Product $product,
    ): float {
        try {
            return $this->unitConverter->convert($quantity, $from, $to, $product, UnitConverter::PRECISION);
        } catch (UnitConversionException $e) {
            throw new BomException($e->getMessage());
        }
    }
}
