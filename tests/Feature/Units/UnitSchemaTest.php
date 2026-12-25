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
use App\Models\ProductUnitSetting;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\UnitConversion;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unit & packaging schema contract (PLAN Phase 3 task 3.1, doc §6.1/§6.2):
 * global catalogue with globally unique unit codes, dimension-scoped
 * conversions guarded by FKs, company-scoped product unit settings, and the
 * product-specific override table that is the only escape hatch from the
 * dimension guard.
 */
class UnitSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitCatalogueSeeder::class);
        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AAA']);
    }

    private function makeProduct(): Product
    {
        $type = ProductType::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => 'FAB'],
            ['name' => 'Fabric'],
        );

        return Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);
    }

    // ------------------------------------------------- global catalogue rules

    public function test_unit_codes_are_unique_globally_not_per_company(): void
    {
        $kg = Unit::where('code', 'KG')->firstOrFail();

        $this->expectException(QueryException::class);

        Unit::create(['unit_category_id' => $kg->unit_category_id, 'code' => 'KG', 'name' => 'Kilogram again']);
    }

    public function test_units_cannot_be_deleted_while_a_conversion_references_them(): void
    {
        $kg = Unit::where('code', 'KG')->firstOrFail();

        $this->expectException(QueryException::class);

        $kg->delete();
    }

    public function test_a_category_cannot_be_deleted_while_it_still_holds_units(): void
    {
        $weight = UnitCategory::where('code', 'WGT')->firstOrFail();

        $this->assertTrue($weight->hasChildren());

        $this->expectException(QueryException::class);

        $weight->delete();
    }

    public function test_conversion_pair_is_unique_so_one_factor_is_unambiguous(): void
    {
        $kg = Unit::where('code', 'KG')->firstOrFail();
        $g = Unit::where('code', 'G')->firstOrFail();

        $this->expectException(QueryException::class);

        UnitConversion::create(['from_unit_id' => $kg->id, 'to_unit_id' => $g->id, 'factor' => 999]);
    }

    public function test_conversion_never_crosses_categories(): void
    {
        // Every seeded pair must sit inside one category — the stored data
        // itself can never encode a kg→m style relationship.
        $violations = UnitConversion::query()
            ->get()
            ->filter(fn (UnitConversion $conversion) => ! $conversion->isDimensionConsistent())
            ->all();

        $this->assertSame([], $violations);
    }

    // --------------------------------------------- product-scoped unit config

    public function test_product_unit_settings_are_unique_per_product_and_company_scoped(): void
    {
        $product = $this->makeProduct();
        $kg = Unit::where('code', 'KG')->firstOrFail();

        $setting = ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'stock_unit_id' => $kg->id,
        ]);

        $this->assertSame(1, ProductUnitSetting::forCompany($this->company->id)->count());
        $this->assertSame(0, ProductUnitSetting::forCompany(null)->count());

        $this->expectException(QueryException::class);

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $setting->product_id,
        ]);
    }

    public function test_deleting_a_product_removes_its_unit_settings(): void
    {
        $product = $this->makeProduct();
        $kg = Unit::where('code', 'KG')->firstOrFail();

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'stock_unit_id' => $kg->id,
        ]);

        $product->delete();

        $this->assertSame(0, ProductUnitSetting::count());
    }

    public function test_product_specific_conversion_overrides_are_unique_per_product_and_pair(): void
    {
        $product = $this->makeProduct();
        $roll = Unit::where('code', 'ROLL')->firstOrFail();
        $metre = Unit::where('code', 'M')->firstOrFail();

        // The documented escape hatch: an otherwise non-convertible package
        // type may relate to metres FOR THIS PRODUCT (doc §6.2).
        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'from_unit_id' => $roll->id,
            'to_unit_id' => $metre->id,
            'factor' => 45,
            'note' => 'Standard roll length',
        ]);

        $this->assertSame(1, ProductUnitConversion::forCompany($this->company->id)->count());
        $this->assertSame(0, ProductUnitConversion::forCompany(null)->count());

        $this->expectException(QueryException::class);

        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'from_unit_id' => $roll->id,
            'to_unit_id' => $metre->id,
            'factor' => 50,
        ]);
    }

    public function test_deleting_a_referenced_unit_is_blocked_so_product_settings_survive(): void
    {
        $product = $this->makeProduct();
        $roll = Unit::where('code', 'ROLL')->firstOrFail();
        $metre = Unit::where('code', 'M')->firstOrFail();

        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $product->id,
            'from_unit_id' => $roll->id,
            'to_unit_id' => $metre->id,
            'factor' => 45,
        ]);

        $this->expectException(QueryException::class);

        $metre->delete();
    }
}
