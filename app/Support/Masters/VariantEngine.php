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

namespace App\Support\Masters;

use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Variant engine (PLAN Phase 2, task 2.4).
 *
 * A product's *variant axes* are its attributes that are both `is_variant`
 * and option-based (`dropdown`/`multiselect`). The engine:
 *
 *  1. takes the cartesian product of every axis's options (auto-combine),
 *  2. derives a SKU per combination from the product code + option tokens,
 *  3. persists combinations idempotently keyed by `combo_hash`, so
 *     re-running never duplicates and stale combos are *deactivated*
 *     (inventory in later phases may already reference them — never deleted).
 *
 * Identity rules enforced here (PLAN §8):
 *  - `combo_hash`  unique per product  → the same combination can't exist twice
 *  - `sku`         unique per company  → SKU clashes surface as VariantException
 *
 * All lookups are preloaded per sync(): no query runs inside the loop.
 */
class VariantEngine
{
    /**
     * The product's variant axes, in attribute-code order.
     *
     * @return EloquentCollection<int, ProductAttribute>
     */
    public function axes(Product $product): EloquentCollection
    {
        return ProductAttribute::query()
            ->where('company_id', $product->company_id)
            ->where('is_variant', true)
            ->whereIn('data_type', ProductAttribute::TYPE_OPTION_BASED)
            ->active()
            ->with(['options' => fn ($query) => $query->orderBy('sort_order')->orderBy('value')])
            ->orderBy('code')
            ->get();
    }

    /**
     * Every combination of the axes as `attribute_id => ['code' => …, 'value' => …]`.
     *
     * No axes, or an axis with zero options ⇒ zero combinations (nothing can
     * be built), which sync() turns into "deactivate all existing variants".
     *
     * @return array<int, array<int, array{code: string, value: string}>>
     */
    public function combinations(Product $product): array
    {
        $axes = [];

        foreach ($this->axes($product) as $axis) {
            if ($axis->options->isEmpty()) {
                return []; // unconfigured axis ⇒ nothing can be combined
            }

            $axes[] = [
                'id' => $axis->id,
                'options' => $axis->options
                    ->map(fn ($option) => ['code' => $axis->code, 'value' => $option->value])
                    ->all(),
            ];
        }

        if ($axes === []) {
            return [];
        }

        $combinations = [[]];

        foreach ($axes as $axis) {
            $expanded = [];

            foreach ($combinations as $combination) {
                foreach ($axis['options'] as $entry) {
                    $expanded[] = $combination + [$axis['id'] => $entry];
                }
            }

            $combinations = $expanded;
        }

        return $combinations;
    }

    /** Stable identity of one combination (ordered attribute ids → values). */
    public function hash(array $combination): string
    {
        ksort($combination);

        $parts = [];

        foreach ($combination as $attributeId => $entry) {
            $parts[] = $attributeId.'='.$entry['value'];
        }

        return sha1(implode('|', $parts));
    }

    /**
     * SKU built from the product code and each option's SKU token:
     * product POP1 + colour "Dark Blue" (code DB) + size "S" → POP1-DB-S.
     *
     * @param  array<int, array{code: string, value: string}>  $combination
     */
    public function skuFor(Product $product, array $combination): string
    {
        return $this->skuFrom($product, $combination, $this->tokenMap($product));
    }

    /**
     * Generate / refresh / deactivate variants so the stored set exactly
     * mirrors the current axes — safe to run repeatedly (idempotent).
     *
     * Runs in one transaction: a SKU collision half-way through must not
     * leave a partially generated set behind.
     */
    public function sync(Product $product): VariantSyncResult
    {
        return DB::transaction(fn (): VariantSyncResult => $this->generate($product));
    }

    private function generate(Product $product): VariantSyncResult
    {
        $tokens = $this->tokenMap($product);
        $combinations = $this->combinations($product);

        $created = 0;
        $updated = 0;
        $seen = [];
        $skus = [];
        $hashesToKeep = [];

        foreach ($combinations as $combination) {
            $hash = $this->hash($combination);
            $hashesToKeep[] = $hash;

            $sku = $this->skuFrom($product, $combination, $tokens);
            $this->assertSkuFree($product, $sku, $skus);
            $skus[] = $sku;

            $name = $product->name.' — '.implode(' / ', $this->orderedValues($combination));

            $variant = $product->variants()->where('combo_hash', $hash)->first();

            if ($variant === null) {
                $product->variants()->create([
                    'company_id' => $product->company_id,
                    'sku' => $sku,
                    'name' => $name,
                    'combination' => $combination,
                    'combo_hash' => $hash,
                ]);

                $created++;
            } elseif ($variant->sku !== $sku
                || $variant->name !== $name
                || $variant->combination != $combination
                || ! $variant->is_active) {
                $variant->update([
                    'sku' => $sku,
                    'name' => $name,
                    'combination' => $combination,
                    'is_active' => true,
                ]);

                $updated++;
            }
        }

        // Combos that no longer exist (option removed / axis switched off)
        // are deactivated, never deleted — downstream stock may reference them.
        $stale = $product->variants()->where('is_active', true);

        $deactivated = $hashesToKeep === []
            ? $stale->update(['is_active' => false])
            : $stale->whereNotIn('combo_hash', $hashesToKeep)->update(['is_active' => false]);

        return new VariantSyncResult($created, $updated, (int) $deactivated, $skus);
    }

    // ------------------------------------------------------------------ helpers

    /**
     * option tokens per axis: [attribute code] => [option value] => SKU token.
     *
     * @return array<string, array<string, string>>
     */
    private function tokenMap(Product $product): array
    {
        $map = [];

        foreach ($this->axes($product) as $axis) {
            foreach ($axis->options as $option) {
                $map[$axis->code][$option->value] = $option->skuToken();
            }
        }

        return $map;
    }

    /**
     * @param  array<int, array{code: string, value: string}>  $combination
     * @param  array<string, array<string, string>>  $tokens
     */
    private function skuFrom(Product $product, array $combination, array $tokens): string
    {
        $entries = $this->orderedEntries($combination);

        $parts = [strtoupper($product->code)];

        foreach ($entries as [$code, $value]) {
            $parts[] = strtoupper($tokens[$code][$value] ?? preg_replace('/[^A-Za-z0-9]+/', '', $value) ?: 'X');
        }

        return implode('-', $parts);
    }

    /**
     * @param  array<int, array{code: string, value: string}>  $combination
     * @return array<int, array{0: string, 1: string}>
     */
    private function orderedEntries(array $combination): array
    {
        uasort($combination, fn (array $a, array $b): int => strcmp($a['code'], $b['code']));

        return array_map(
            fn (array $entry): array => [$entry['code'], $entry['value']],
            array_values($combination),
        );
    }

    /** @return array<int, string> option values in axis-code order */
    private function orderedValues(array $combination): array
    {
        return array_column($this->orderedEntries($combination), 1);
    }

    /**
     * @param  array<int, string>  $alreadyGenerated
     */
    private function assertSkuFree(Product $product, string $sku, array $alreadyGenerated): void
    {
        if (in_array($sku, $alreadyGenerated, true)) {
            throw new VariantException(
                "Two different combinations produce the same SKU [{$sku}] — set explicit codes on the attribute options.",
            );
        }

        // Not `$product->variants()` — that relation already pins product_id,
        // which would make the cross-product clash check below impossible.
        $clash = ProductVariant::query()
            ->where('company_id', $product->company_id)
            ->where('sku', $sku)
            ->where('product_id', '!=', $product->id)
            ->exists();

        if ($clash) {
            throw new VariantException(
                "SKU [{$sku}] is already used by another product in this company.",
            );
        }
    }
}
