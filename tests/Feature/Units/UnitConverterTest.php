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

use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\Unit;
use App\Models\UnitConversion;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UnitConverter contract (PLAN Phase 3 task 3.2, doc §6.2):
 * standard conversions only inside one dimension, product-specific
 * overrides as the only escape hatch, precision/rounding rules, and a
 * friendly refusal for every impossible conversion.
 */
class UnitConverterTest extends TestCase
{
    use RefreshDatabase;

    private UnitConverter $converter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitCatalogueSeeder::class);
        $this->converter = app(UnitConverter::class);
    }

    private function makeProduct(string $code = 'POP1'): Product
    {
        $company = Company::firstOrCreate(['code' => 'AAA'], ['name' => 'Alpha Mills']);
        $type = ProductType::firstOrCreate(
            ['company_id' => $company->id, 'code' => 'FAB'],
            ['name' => 'Fabric'],
        );

        return Product::create([
            'company_id' => $company->id,
            'product_type_id' => $type->id,
            'code' => $code,
            'name' => 'Cotton Poplin '.$code,
        ]);
    }

    // ------------------------------------------------------- compatible pairs

    public function test_weight_length_area_and_volume_conversions(): void
    {
        $this->assertSame(1000.0, $this->converter->convert(1, 'kg', 'g'));
        $this->assertSame(0.5, $this->converter->convert(500, 'g', 'kg'));
        $this->assertEqualsWithDelta(1.09361, $this->converter->convert(1, 'm', 'yard'), 0.00001);
        $this->assertEqualsWithDelta(10.76391, $this->converter->convert(1, 'm2', 'ft2'), 0.00001);
        $this->assertSame(2500.0, $this->converter->convert(2.5, 'l', 'ml'));
    }

    public function test_count_converts_because_the_relationship_is_defined(): void
    {
        $this->assertSame(36.0, $this->converter->convert(3, 'doz', 'pc'));
        $this->assertSame(12.0, $this->converter->convert(1, 'doz', 'pc'));
    }

    public function test_identity_conversion_needs_no_stored_row(): void
    {
        $kg = Unit::where('code', 'KG')->firstOrFail();

        $this->assertSame(12.5, $this->converter->convert(12.5, $kg, 'KG'));
    }

    public function test_units_may_be_referenced_by_model_id_or_code(): void
    {
        $metre = Unit::where('code', 'M')->firstOrFail();

        $this->assertSame(100.0, $this->converter->convert(1, $metre, 'CM'));
        $this->assertSame(100.0, $this->converter->convert(1, $metre->id, 'CM'));
        $this->assertSame(100.0, $this->converter->convert(1, 'm', 'cm'));
    }

    // ------------------------------------------------------ precision/rounding

    public function test_results_round_half_up_to_six_decimals(): void
    {
        // 1 piece = 1/12 dozen = 0.08333333… → six decimals
        $this->assertSame(0.083333, $this->converter->convert(1, 'pc', 'doz'));

        // Round trip keeps the quantity stable to PRECISION decimals
        $inches = $this->converter->convert(45.5, 'm', 'inch');
        $this->assertSame(45.5, $this->converter->convert($inches, 'inch', 'm'));

        // Explicit precision override for callers that need more digits
        $this->assertSame(0.0833333, $this->converter->convert(1, 'pc', 'doz', null, 7));
    }

    // ------------------------------------------------------------- refusals

    public function test_kilograms_never_convert_to_metres(): void
    {
        $this->expectException(UnitConversionException::class);
        $this->expectExceptionMessage('different dimensions');

        $this->converter->convert(5, 'kg', 'm');
    }

    public function test_area_never_converts_to_length(): void
    {
        $this->expectException(UnitConversionException::class);

        $this->converter->convert(5, 'm2', 'm');
    }

    public function test_package_types_are_not_physical_units(): void
    {
        $this->expectException(UnitConversionException::class);
        $this->expectExceptionMessage('package type');

        $this->converter->convert(2, 'roll', 'm');
    }

    public function test_an_undefined_relationship_inside_a_dimension_is_refused(): void
    {
        // both are lengths, but no row links them
        UnitConversion::where('from_unit_id', Unit::where('code', 'M')->firstOrFail()->id)
            ->where('to_unit_id', Unit::where('code', 'INCH')->firstOrFail()->id)
            ->delete();

        $this->expectException(UnitConversionException::class);
        $this->expectExceptionMessage('No conversion is defined');

        $this->converter->convert(1, 'm', 'inch');
    }

    public function test_an_inactive_conversion_or_unit_is_refused(): void
    {
        $metre = Unit::where('code', 'M')->firstOrFail();
        $cm = Unit::where('code', 'CM')->firstOrFail();

        UnitConversion::where('from_unit_id', $metre->id)
            ->where('to_unit_id', $cm->id)
            ->update(['is_active' => false]);

        $this->expectException(UnitConversionException::class);
        $this->expectExceptionMessage('No conversion is defined');

        try {
            $this->converter->convert(1, 'm', 'cm');
        } finally {
            UnitConversion::where('from_unit_id', $metre->id)
                ->where('to_unit_id', $cm->id)
                ->update(['is_active' => true, 'factor' => 100]);
        }
    }

    public function test_deactivated_units_are_refused(): void
    {
        Unit::where('code', 'CM')->update(['is_active' => false]);

        $this->expectException(UnitConversionException::class);
        $this->expectExceptionMessage('CM is deactivated');

        $this->converter->convert(1, 'm', 'cm');
    }

    public function test_unknown_unit_codes_are_refused(): void
    {
        $this->expectException(UnitConversionException::class);
        $this->expectExceptionMessage('Unknown unit');

        $this->converter->convert(1, 'parsec', 'm');
    }

    public function test_can_convert_answers_without_throwing(): void
    {
        $this->assertTrue($this->converter->canConvert('kg', 'g'));
        $this->assertFalse($this->converter->canConvert('kg', 'm'));
        $this->assertFalse($this->converter->canConvert('roll', 'm'));
        $this->assertFalse($this->converter->canConvert('parsec', 'm'));
    }

    // ---------------------------------------------------- product-specific

    public function test_product_specific_conversion_bridges_package_to_measure(): void
    {
        $product = $this->makeProduct();

        // Not convertibly related in the catalogue…
        $this->assertFalse($this->converter->canConvert('roll', 'm'));

        // …until this product declares 1 roll = 45 m (doc §6.3 fabric example).
        ProductUnitConversion::create([
            'company_id' => $product->company_id,
            'product_id' => $product->id,
            'from_unit_id' => Unit::where('code', 'ROLL')->firstOrFail()->id,
            'to_unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'factor' => 45,
            'note' => 'Standard roll length',
        ]);

        $this->assertSame(450.0, $this->converter->convert(10, 'roll', 'm', $product));
        $this->assertTrue($this->converter->canConvert('roll', 'm', $product));

        // Another product still gets the standard refusal.
        $other = $this->makeProduct('POP2');
        $this->assertFalse($this->converter->canConvert('roll', 'm', $other));
    }

    public function test_product_override_wins_over_the_standard_catalogue(): void
    {
        $product = $this->makeProduct();

        $this->assertSame(36.0, $this->converter->convert(3, 'doz', 'pc', $product));

        ProductUnitConversion::create([
            'company_id' => $product->company_id,
            'product_id' => $product->id,
            'from_unit_id' => Unit::where('code', 'DOZ')->firstOrFail()->id,
            'to_unit_id' => Unit::where('code', 'PC')->firstOrFail()->id,
            'factor' => 10, // non-standard packing of "dozen" for this product
        ]);

        $this->assertSame(30.0, $this->converter->convert(3, 'doz', 'pc', $product));
        // Everyone else keeps the standard 12.
        $this->assertSame(36.0, $this->converter->convert(3, 'doz', 'pc'));
    }

    public function test_inactive_product_override_is_ignored(): void
    {
        $product = $this->makeProduct();

        $override = ProductUnitConversion::create([
            'company_id' => $product->company_id,
            'product_id' => $product->id,
            'from_unit_id' => Unit::where('code', 'ROLL')->firstOrFail()->id,
            'to_unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'factor' => 45,
            'is_active' => false,
        ]);

        $this->assertFalse($override->is_active);
        $this->assertFalse($this->converter->canConvert('roll', 'm', $product));
    }
}
