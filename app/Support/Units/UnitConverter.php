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

namespace App\Support\Units;

use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use App\Models\UnitConversion;

/**
 * The single authority for quantity conversion (PLAN §2 architecture: "Unit
 * conversion should be a shared service used by purchase, inventory, formulas,
 * BOM, sales and production"; doc §6.2).
 *
 * Resolution order:
 *   1. identity            — kg → kg needs no row,
 *   2. product override    — a validated product-specific conversion may even
 *                             bridge otherwise incompatible dimensions
 *                             (roll → metre for THIS fabric),
 *   3. standard catalogue  — only inside one convertible category, only when
 *                             a relationship row actually exists.
 *
 * Everything that fails raises {@see UnitConversionException} with a message
 * the user can act on. Rounding (doc §6.2): results are rounded half-up to
 * {@see self::PRECISION} decimals, matching the decimal(20,6) quantity column
 * used for stock.
 */
class UnitConverter
{
    /** Decimal places kept on every converted quantity. */
    public const PRECISION = 6;

    /**
     * Convert $quantity from $from into $to (rounded, see PRECISION).
     *
     * @param  Unit|int|string  $from  unit model, id, or code (case-insensitive)
     *
     * @throws UnitConversionException
     */
    public function convert(
        float $quantity,
        Unit|int|string $from,
        Unit|int|string $to,
        ?Product $product = null,
        int $precision = self::PRECISION,
    ): float {
        return round($quantity * $this->factor($from, $to, $product), $precision);
    }

    /**
     * The factor to multiply by (1.0 for identity).
     *
     *
     * @throws UnitConversionException
     */
    public function factor(Unit|int|string $from, Unit|int|string $to, ?Product $product = null): float
    {
        $fromUnit = $this->resolve($from);
        $toUnit = $this->resolve($to);

        if ($fromUnit->id === $toUnit->id) {
            return 1.0;
        }

        if ($product !== null) {
            $override = ProductUnitConversion::query()
                ->where('product_id', $product->id)
                ->where('from_unit_id', $fromUnit->id)
                ->where('to_unit_id', $toUnit->id)
                ->where('is_active', true)
                ->first();

            if ($override !== null) {
                return (float) $override->factor;
            }
        }

        return $this->standardFactor($fromUnit, $toUnit);
    }

    /** Non-throwing variant of {@see factor()} for UI hints and guards. */
    public function canConvert(Unit|int|string $from, Unit|int|string $to, ?Product $product = null): bool
    {
        try {
            $this->factor($from, $to, $product);
        } catch (UnitConversionException) {
            return false;
        }

        return true;
    }

    /**
     * @throws UnitConversionException
     */
    private function standardFactor(Unit $fromUnit, Unit $toUnit): float
    {
        if (! $fromUnit->is_active || ! $toUnit->is_active) {
            $inactive = ! $fromUnit->is_active ? $fromUnit : $toUnit;

            throw new UnitConversionException("Unit {$inactive->code} is deactivated.");
        }

        $fromCategory = $fromUnit->category;
        $toCategory = $toUnit->category;

        // Package/container types are never physical units (doc §6.1): their
        // quantity is product configuration or an actual measurement.
        if (($fromCategory?->is_convertible === false) || ($toCategory?->is_convertible === false)) {
            $package = $fromCategory?->is_convertible === false ? $fromUnit : $toUnit;

            throw new UnitConversionException(
                "{$package->code} is a package type, not a measurement unit — convert it through a product-specific conversion."
            );
        }

        if ($fromCategory === null || $toCategory === null || $fromCategory->id !== $toCategory->id) {
            throw new UnitConversionException(
                "Cannot convert {$fromUnit->code} to {$toUnit->code}: {$fromCategory?->name} and {$toCategory?->name} measure different dimensions."
            );
        }

        $conversion = UnitConversion::query()
            ->where('from_unit_id', $fromUnit->id)
            ->where('to_unit_id', $toUnit->id)
            ->where('is_active', true)
            ->first();

        if ($conversion === null) {
            throw new UnitConversionException(
                "No conversion is defined from {$fromUnit->code} to {$toUnit->code}."
            );
        }

        return (float) $conversion->factor;
    }

    /**
     * @throws UnitConversionException
     */
    private function resolve(Unit|int|string $unit): Unit
    {
        if ($unit instanceof Unit) {
            return $unit;
        }

        $resolved = is_int($unit)
            ? Unit::find($unit)
            : Unit::query()->where('code', strtoupper($unit))->first();

        if ($resolved === null) {
            throw new UnitConversionException("Unknown unit: {$unit}.");
        }

        return $resolved;
    }
}
