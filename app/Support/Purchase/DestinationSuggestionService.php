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

namespace App\Support\Purchase;

use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\PurchaseOrderItem;

/**
 * Storage destination suggestion engine for GRN lines (PLAN Phase 5, doc §7.4).
 *
 * Priority order:
 *   1. `po_line_target`         — active target_godown_id / target_location_id on the PO line
 *   2. `product_default`        — active default_godown_id / default_location_id on the product
 *   3. `classification_default` — `stage_material` → active `DYE` godown; others → active `MAIN`
 *   4. `company_fallback`       — first active godown in the company
 *   5. `none`                   — company has no active godowns
 */
class DestinationSuggestionService
{
    public const RULE_PO_LINE_TARGET = 'po_line_target';

    public const RULE_PRODUCT_DEFAULT = 'product_default';

    public const RULE_CLASSIFICATION_DEFAULT = 'classification_default';

    public const RULE_COMPANY_FALLBACK = 'company_fallback';

    public const RULE_NONE = 'none';

    /**
     * Resolve the suggested `(godown_id, location_id, rule)` tuple.
     *
     * @return array{godown_id: int|null, location_id: int|null, rule: string}
     */
    public function suggest(
        int $companyId,
        Product $product,
        string $classification,
        ?PurchaseOrderItem $poItem = null,
    ): array {
        // 1. PO line target
        if ($poItem !== null && $poItem->target_godown_id !== null) {
            $godown = $this->activeGodownById($companyId, (int) $poItem->target_godown_id);

            if ($godown !== null) {
                $locationId = $this->activeLocationId(
                    $companyId,
                    $godown->id,
                    $poItem->target_location_id !== null ? (int) $poItem->target_location_id : null,
                );

                return [
                    'godown_id' => $godown->id,
                    'location_id' => $locationId,
                    'rule' => self::RULE_PO_LINE_TARGET,
                ];
            }
        }

        // 2. Product default destination
        if ($product->company_id === $companyId && $product->default_godown_id !== null) {
            $godown = $this->activeGodownById($companyId, (int) $product->default_godown_id);

            if ($godown !== null) {
                $locationId = $this->activeLocationId(
                    $companyId,
                    $godown->id,
                    $product->default_location_id !== null ? (int) $product->default_location_id : null,
                );

                return [
                    'godown_id' => $godown->id,
                    'location_id' => $locationId,
                    'rule' => self::RULE_PRODUCT_DEFAULT,
                ];
            }
        }

        // 3. Classification convention
        $preferredCode = $classification === PurchaseOrderItem::CLASS_STAGE_MATERIAL ? 'DYE' : 'MAIN';
        $byCode = Godown::query()
            ->where('company_id', $companyId)
            ->where('code', $preferredCode)
            ->where('is_active', true)
            ->first();

        if ($byCode !== null) {
            return [
                'godown_id' => $byCode->id,
                'location_id' => null,
                'rule' => self::RULE_CLASSIFICATION_DEFAULT,
            ];
        }

        // 4. First active godown in company
        $fallback = Godown::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($fallback !== null) {
            return [
                'godown_id' => $fallback->id,
                'location_id' => null,
                'rule' => self::RULE_COMPANY_FALLBACK,
            ];
        }

        return [
            'godown_id' => null,
            'location_id' => null,
            'rule' => self::RULE_NONE,
        ];
    }

    /**
     * Exact destination override rule (SPEC §3 #6):
     *  - If `$suggestedGodownId === null`: not an override.
     *  - Changing godown is an override.
     *  - When `$suggestedLocationId !== null`, choosing a different location is an override.
     *  - Refining `location_id` from `null` to a specific bin inside `$suggestedGodownId` is NOT an override.
     */
    public function isOverride(
        ?int $suggestedGodownId,
        ?int $suggestedLocationId,
        int $actualGodownId,
        ?int $actualLocationId,
    ): bool {
        if ($suggestedGodownId === null) {
            return false;
        }

        if ($actualGodownId !== $suggestedGodownId) {
            return true;
        }

        if ($suggestedLocationId !== null && $actualLocationId !== $suggestedLocationId) {
            return true;
        }

        return false;
    }

    private function activeGodownById(int $companyId, int $godownId): ?Godown
    {
        return Godown::query()
            ->where('id', $godownId)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->first();
    }

    private function activeLocationId(int $companyId, int $godownId, ?int $locationId): ?int
    {
        if ($locationId === null) {
            return null;
        }

        $exists = Location::query()
            ->where('id', $locationId)
            ->where('company_id', $companyId)
            ->where('godown_id', $godownId)
            ->where('is_active', true)
            ->exists();

        return $exists ? $locationId : null;
    }
}
