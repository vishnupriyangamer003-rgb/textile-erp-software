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

namespace Database\Seeders;

use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\UnitConversion;
use Illuminate\Database\Seeder;

/**
 * Unit catalogue (PLAN Phase 3, doc §6.1) — GLOBAL, one copy for the whole
 * install, idempotent via updateOrCreate (R3).
 *
 * Categories mirror the spec table: weight, length, area, volume, count,
 * the three textile families and packaging. Conversion pairs are generated
 * from each unit's factor **to the category base unit**, so a relationship
 * that is never given a factor simply never exists (count rule), and the
 * packaging category gets no factors at all — a package is not a physical
 * unit.
 *
 * factor semantics in this file: quantity_in_category_base = qty × base_factor.
 * `unit_conversions.factor` itself is always source→target.
 */
class UnitCatalogueSeeder extends Seeder
{
    /**
     * category code => [name, description, convertible, [unit code, name, symbol, base factor]]
     */
    private const CATALOGUE = [
        'WGT' => [
            'name' => 'Weight',
            'description' => 'Mass measurements (kg, g, tonne)',
            'units' => [
                ['KG', 'Kilogram', 'kg', 1],
                ['G', 'Gram', 'g', 0.001],
                ['TONNE', 'Tonne', 't', 1000],
            ],
        ],
        'LEN' => [
            'name' => 'Length',
            'description' => 'Linear measurements (metre, centimetre, yard)',
            'units' => [
                ['M', 'Metre', 'm', 1],
                ['CM', 'Centimetre', 'cm', 0.01],
                ['MM', 'Millimetre', 'mm', 0.001],
                ['YARD', 'Yard', 'yd', 0.9144],
                ['INCH', 'Inch', 'in', 0.0254],
            ],
        ],
        'ARA' => [
            'name' => 'Area',
            'description' => 'Surface measurements (m², ft²)',
            'units' => [
                ['M2', 'Square metre', 'm²', 1],
                ['CM2', 'Square centimetre', 'cm²', 0.0001],
                ['FT2', 'Square foot', 'ft²', 0.09290304],
                ['YARD2', 'Square yard', 'yd²', 0.83612736],
            ],
        ],
        'VOL' => [
            'name' => 'Volume',
            'description' => 'Capacity measurements (litre, millilitre)',
            'units' => [
                ['L', 'Litre', 'l', 1],
                ['ML', 'Millilitre', 'ml', 0.001],
            ],
        ],
        'CNT' => [
            'name' => 'Count',
            'description' => 'Discrete items — conversions only where a relationship is defined',
            'units' => [
                ['PC', 'Piece', 'pc', 1],
                ['DOZ', 'Dozen', 'dz', 12],
            ],
        ],
        'TLD' => [
            'name' => 'Linear density (textile)',
            'description' => 'Yarn fineness: tex, denier, dtex (mass per unit length)',
            'units' => [
                ['TEX', 'Tex', 'tex', 1],
                ['DTEX', 'Decitex', 'dtex', 0.1],
                ['DEN', 'Denier', 'den', 0.11111111],
            ],
        ],
        'TAD' => [
            'name' => 'Areal density (textile)',
            'description' => 'Fabric weight: GSM and ounce per square yard',
            'units' => [
                ['GSM', 'Grams per square metre', 'g/m²', 1],
                ['OZYD', 'Ounce per square yard', 'oz/yd²', 33.905747],
            ],
        ],
        'YCN' => [
            'name' => 'Yarn count (textile)',
            'description' => 'Spun yarn count: Nm and Ne (length per unit mass)',
            'units' => [
                ['NM', 'Metric count', 'Nm', 1],
                ['NE', 'English count', 'Ne', 1.6933627],
            ],
        ],
        'PKG' => [
            'name' => 'Packaging',
            'description' => 'Container types — quantity comes from product configuration or actual measurement',
            'convertible' => false,
            'units' => [
                ['ROLL', 'Roll', 'roll'],
                ['BAG', 'Bag', 'bag'],
                ['BOX', 'Box', 'box'],
                ['BUNDLE', 'Bundle', 'bundle'],
                ['CONE', 'Cone', 'cone'],
                ['BALE', 'Bale', 'bale'],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::CATALOGUE as $categoryCode => $definition) {
            $category = UnitCategory::updateOrCreate(
                ['code' => $categoryCode],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'is_convertible' => $definition['convertible'] ?? true,
                    'sort_order' => $this->sortOrderFor($categoryCode),
                    'is_active' => true,
                ],
            );

            $this->seedUnits($category, $definition['units'], $categoryCode === 'PKG');
        }
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string, 3?: float}>  $units
     */
    private function seedUnits(UnitCategory $category, array $units, bool $withoutConversions): void
    {
        $baseFactors = [];

        foreach ($units as $sortOrder => $definition) {
            $code = $definition[0];
            $baseFactor = $definition[3] ?? null;

            $unit = Unit::updateOrCreate(
                ['code' => $code],
                [
                    'unit_category_id' => $category->id,
                    'name' => $definition[1],
                    'symbol' => $definition[2],
                    'is_base' => $sortOrder === 0,
                    'sort_order' => $sortOrder,
                    'is_active' => true,
                ],
            );

            if ($baseFactor !== null) {
                $baseFactors[$code] = $unit;
            }
        }

        if ($withoutConversions || count($baseFactors) < 2) {
            return;
        }

        $this->seedPairs($baseFactors, $units);
    }

    /**
     * Every ordered pair (A→B and B→A), factor = base(A) / base(B).
     *
     * @param  array<string, Unit>  $unitsById
     * @param  array<int, array{0: string, 1: string, 2: string, 3?: float}>  $units
     */
    private function seedPairs(array $unitsById, array $units): void
    {
        $factors = [];
        foreach ($units as $definition) {
            if (isset($definition[3])) {
                $factors[$definition[0]] = $definition[3];
            }
        }

        foreach ($factors as $fromCode => $fromFactor) {
            foreach ($factors as $toCode => $toFactor) {
                if ($fromCode === $toCode) {
                    continue;
                }

                UnitConversion::updateOrCreate(
                    [
                        'from_unit_id' => $unitsById[$fromCode]->id,
                        'to_unit_id' => $unitsById[$toCode]->id,
                    ],
                    [
                        // quantity_target = quantity_source × factor, and
                        // quantity_base = quantity × base_factor, so
                        // factor = base_factor(source) / base_factor(target).
                        'factor' => round($fromFactor / $toFactor, 8),
                        'is_active' => true,
                    ],
                );
            }
        }
    }

    private function sortOrderFor(string $code): int
    {
        return array_search($code, array_keys(self::CATALOGUE), true) ?: 0;
    }
}
