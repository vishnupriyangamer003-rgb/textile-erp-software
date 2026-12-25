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

namespace Tests\Feature\Units;

use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\UnitConversion;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unit catalogue contract (PLAN Phase 3 task 3.1): the seeded catalogue must
 * mirror doc §6.1 exactly — seven convertible measurement families, packaging
 * with NO factors, both directions for every defined relationship, and full
 * idempotency so `db:seed` can run repeatedly (R3).
 */
class UnitCatalogueSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitCatalogueSeeder::class);
    }

    private function factor(string $from, string $to): float
    {
        $fromUnit = Unit::where('code', $from)->firstOrFail();
        $toUnit = Unit::where('code', $to)->firstOrFail();

        return UnitConversion::where('from_unit_id', $fromUnit->id)
            ->where('to_unit_id', $toUnit->id)
            ->firstOrFail()
            ->factor;
    }

    public function test_the_documented_categories_and_units_are_seeded(): void
    {
        $expectedCategories = ['WGT', 'LEN', 'ARA', 'VOL', 'CNT', 'TLD', 'TAD', 'YCN', 'PKG'];

        $this->assertSame($expectedCategories, UnitCategory::orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(9, UnitCategory::count());
        $this->assertSame(29, Unit::count());
    }

    public function test_seeding_twice_changes_nothing(): void
    {
        $before = [
            UnitCategory::count(),
            Unit::count(),
            UnitConversion::count(),
            UnitConversion::min('factor'),
            UnitConversion::max('factor'),
        ];

        $this->seed(UnitCatalogueSeeder::class);

        $this->assertSame($before, [
            UnitCategory::count(),
            Unit::count(),
            UnitConversion::count(),
            UnitConversion::min('factor'),
            UnitConversion::max('factor'),
        ]);
    }

    // ------------------------------------------------- dimension conversions

    public function test_weight_and_length_conversions_match_the_standard_factors(): void
    {
        $this->assertSame(1000.0, $this->factor('KG', 'G'));
        $this->assertSame(0.001, $this->factor('G', 'KG'));
        $this->assertEqualsWithDelta(1.09361, $this->factor('M', 'YARD'), 0.00001);
        $this->assertEqualsWithDelta(0.9144, $this->factor('YARD', 'M'), 0.00001);
        $this->assertSame(100.0, $this->factor('M', 'CM'));
    }

    public function test_area_volume_and_count_relationships_are_defined(): void
    {
        $this->assertEqualsWithDelta(10.76391, $this->factor('M2', 'FT2'), 0.00001);
        $this->assertSame(1000.0, $this->factor('L', 'ML'));
        $this->assertSame(12.0, $this->factor('DOZ', 'PC'));
        $this->assertEqualsWithDelta(0.08333333, $this->factor('PC', 'DOZ'), 0.000001);
    }

    public function test_textile_families_convert_where_a_relationship_exists(): void
    {
        $this->assertSame(10.0, $this->factor('TEX', 'DTEX'));
        $this->assertEqualsWithDelta(0.1, $this->factor('DTEX', 'TEX'), 0.0000001);
        $this->assertEqualsWithDelta(0.11111111, $this->factor('DEN', 'TEX'), 0.0000001);
        $this->assertEqualsWithDelta(33.905747, $this->factor('OZYD', 'GSM'), 0.000001);
        $this->assertEqualsWithDelta(1.6933627, $this->factor('NE', 'NM'), 0.000001);
    }

    public function test_kilograms_never_convert_to_metres(): void
    {
        $kg = Unit::where('code', 'KG')->firstOrFail();
        $metre = Unit::where('code', 'M')->firstOrFail();

        $this->assertSame(0, UnitConversion::where('from_unit_id', $kg->id)
            ->where('to_unit_id', $metre->id)
            ->count());

        // …and no cross-category pair exists anywhere in the catalogue.
        $crossCategory = UnitConversion::query()
            ->whereHas('fromUnit', function ($query) {
                $query->whereHas('category', fn ($c) => $c->where('is_convertible', true));
            })
            ->get()
            ->filter(fn (UnitConversion $conversion) => ! $conversion->isDimensionConsistent())
            ->count();

        $this->assertSame(0, $crossCategory);
    }

    // ------------------------------------------------------------ packaging

    public function test_packaging_units_are_not_physical_units_and_convert_to_nothing(): void
    {
        $packaging = UnitCategory::where('code', 'PKG')->firstOrFail();

        $this->assertFalse($packaging->is_convertible);

        $packagingUnits = Unit::where('unit_category_id', $packaging->id)->pluck('id');

        $this->assertSame(6, $packagingUnits->count());

        $touching = UnitConversion::whereIn('from_unit_id', $packagingUnits)
            ->orWhereIn('to_unit_id', $packagingUnits)
            ->count();

        $this->assertSame(0, $touching);
    }

    public function test_every_conversion_is_active_and_has_a_positive_factor(): void
    {
        $this->assertSame(0, UnitConversion::where('is_active', false)->count());
        $this->assertSame(0, UnitConversion::where('factor', '<=', 0)->count());
    }
}
