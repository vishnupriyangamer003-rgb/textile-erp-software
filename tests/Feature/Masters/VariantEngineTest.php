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

namespace Tests\Feature\Masters;

use App\Models\AttributeOption;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Support\Masters\VariantEngine;
use App\Support\Masters\VariantException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Variant engine (PLAN Phase 2, task 2.4): cartesian auto-combine, idempotent
 * sync, per-company SKU generation, duplicate-combo and SKU-collision rules.
 */
class VariantEngineTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private VariantEngine $engine;

    private ProductAttribute $colour;

    private ProductAttribute $size;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Variant Mills', 'code' => 'VRL']);
        $type = ProductType::create(['company_id' => $this->company->id, 'name' => 'Fabric', 'code' => 'FAB']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'name' => 'Cotton Poplin',
            'code' => 'POP1',
        ]);
        $this->engine = new VariantEngine;

        $this->colour = ProductAttribute::create([
            'company_id' => $this->company->id,
            'name' => 'Colour',
            'code' => 'COLOUR',
            'data_type' => 'dropdown',
            'is_variant' => true,
        ]);
        $this->size = ProductAttribute::create([
            'company_id' => $this->company->id,
            'name' => 'Size',
            'code' => 'SIZE',
            'data_type' => 'dropdown',
            'is_variant' => true,
        ]);

        $this->withOptions($this->colour, ['Red' => 'R'], ['Blue' => 'B']);
        $this->withOptions($this->size, ['Small' => 'S'], ['Large' => 'L']);
    }

    private function withOptions(ProductAttribute $attribute, array ...$pairs): void
    {
        foreach ($pairs as $pair) {
            foreach ($pair as $value => $code) {
                AttributeOption::create([
                    'product_attribute_id' => $attribute->id,
                    'value' => $value,
                    'code' => $code,
                ]);
            }
        }
    }

    // ------------------------------------------------------------------- axes

    public function test_only_option_based_variant_attributes_become_axes(): void
    {
        // is_variant but not option-based — must be ignored (task 2.4 rule)
        ProductAttribute::create([
            'company_id' => $this->company->id,
            'name' => 'Width',
            'code' => 'WIDTH',
            'data_type' => 'measurement',
            'is_variant' => true,
        ]);
        // option-based but not flagged as a variant axis
        ProductAttribute::create([
            'company_id' => $this->company->id,
            'name' => 'Finish',
            'code' => 'FINISH',
            'data_type' => 'dropdown',
        ]);

        $axes = $this->engine->axes($this->product);

        $this->assertSame(['COLOUR', 'SIZE'], $axes->pluck('code')->all(), 'ordered by attribute code');
    }

    public function test_axes_of_other_companies_are_never_used(): void
    {
        $other = Company::create(['name' => 'Rival', 'code' => 'RVL']);
        ProductAttribute::create([
            'company_id' => $other->id,
            'name' => 'Print',
            'code' => 'PRINT',
            'data_type' => 'dropdown',
            'is_variant' => true,
        ]);

        $this->assertSame(2, $this->engine->axes($this->product)->count());
    }

    // ------------------------------------------------------------ combination

    public function test_combinations_are_the_cartesian_product_of_the_axes(): void
    {
        $combinations = $this->engine->combinations($this->product);

        $this->assertCount(4, $combinations, '2 colours × 2 sizes');

        $rendered = array_map(fn (array $c): string => implode('/', array_column($c, 'value')), $combinations);
        $this->assertEqualsCanonicalizing(
            ['Red/Small', 'Red/Large', 'Blue/Small', 'Blue/Large'],
            $rendered,
        );
    }

    public function test_an_axis_without_options_yields_no_combinations_at_all(): void
    {
        AttributeOption::query()->where('product_attribute_id', $this->size->id)->delete();

        $this->assertSame([], $this->engine->combinations($this->product));
    }

    public function test_hash_is_stable_regardless_of_insertion_order(): void
    {
        $a = [10 => ['code' => 'A', 'value' => 'X'], 20 => ['code' => 'B', 'value' => 'Y']];
        $b = [20 => ['code' => 'B', 'value' => 'Y'], 10 => ['code' => 'A', 'value' => 'X']];

        $this->assertSame($this->engine->hash($a), $this->engine->hash($b));
        $this->assertSame(40, strlen($this->engine->hash($a)), 'sha1 hex');
    }

    // ----------------------------------------------------------- auto-combine

    public function test_sync_creates_every_combination_with_generated_skus(): void
    {
        $result = $this->engine->sync($this->product);

        $this->assertSame(4, $result->created);
        $this->assertSame(0, $result->updated);
        $this->assertSame(0, $result->deactivated);
        $this->assertEqualsCanonicalizing(['POP1-R-S', 'POP1-R-L', 'POP1-B-S', 'POP1-B-L'], $result->skus);

        $variant = ProductVariant::where('sku', 'POP1-R-S')->firstOrFail();
        $this->assertSame('Cotton Poplin — Red / Small', $variant->name);
        $this->assertTrue($variant->is_active);
        $this->assertSame('Red', $variant->combination[$this->colour->id]['value']);
        $this->assertSame('COLOUR', $variant->combination[$this->colour->id]['code']);
        $this->assertSame($this->engine->hash($variant->combination), $variant->combo_hash);
    }

    public function test_sync_is_idempotent(): void
    {
        $first = $this->engine->sync($this->product);
        $second = $this->engine->sync($this->product);

        $this->assertSame(4, $first->created);
        $this->assertSame(0, $second->created, 're-running must not duplicate');
        $this->assertSame(0, $second->updated, 'nothing changed → nothing rewritten');
        $this->assertSame(0, $second->deactivated);
        $this->assertSame(4, ProductVariant::count());
        $this->assertEqualsCanonicalizing($first->skus, $second->skus);
    }

    public function test_adding_an_option_only_creates_the_new_combinations(): void
    {
        $this->engine->sync($this->product);
        $originalIds = ProductVariant::pluck('id')->all();

        AttributeOption::create(['product_attribute_id' => $this->colour->id, 'value' => 'Green', 'code' => 'G']);

        $result = $this->engine->sync($this->product);

        $this->assertSame(2, $result->created, 'Green/Small + Green/Large only');
        $this->assertSame(0, $result->deactivated, 'existing combos still exist');
        $this->assertSame(6, ProductVariant::count());

        foreach ($originalIds as $id) {
            $this->assertDatabaseHas('product_variants', ['id' => $id, 'is_active' => true]);
        }
    }

    public function test_removing_an_option_deactivates_its_variants_without_deleting(): void
    {
        $this->engine->sync($this->product);

        AttributeOption::query()
            ->where('product_attribute_id', $this->colour->id)
            ->where('value', 'Red')
            ->delete();

        $result = $this->engine->sync($this->product);

        $this->assertSame(2, $result->deactivated, 'Red/Small + Red/Large');
        $this->assertSame(4, ProductVariant::count(), 'never deleted — stock may reference them');
        $this->assertSame(2, ProductVariant::where('is_active', true)->count());

        // …and the row is resurrected when the option comes back.
        AttributeOption::create(['product_attribute_id' => $this->colour->id, 'value' => 'Red', 'code' => 'R']);

        $back = $this->engine->sync($this->product);

        $this->assertSame(0, $back->created, 'reactivation reuses the original rows');
        $this->assertSame(2, $back->updated, 'both Red combos come back active');
        $this->assertSame(4, ProductVariant::where('is_active', true)->count());
    }

    public function test_product_without_axes_deactivates_all_existing_variants(): void
    {
        $this->engine->sync($this->product);
        ProductAttribute::query()->where('company_id', $this->company->id)->update(['is_variant' => false]);

        $result = $this->engine->sync($this->product);

        $this->assertSame([], $result->skus);
        $this->assertSame(4, $result->deactivated);
        $this->assertSame(4, ProductVariant::count(), 'rows kept for history');
        $this->assertSame(0, ProductVariant::where('is_active', true)->count());
    }

    // ------------------------------------------------------------------- SKU

    public function test_sku_uses_explicit_option_codes_and_survives_value_renames(): void
    {
        $sku = $this->engine->skuFor($this->product, [
            $this->colour->id => ['code' => 'COLOUR', 'value' => 'Blue'],
            $this->size->id => ['code' => 'SIZE', 'value' => 'Large'],
        ]);

        $this->assertSame('POP1-B-L', $sku);
    }

    public function test_sku_collision_with_another_product_is_a_friendly_error(): void
    {
        $type = ProductType::where('company_id', $this->company->id)->firstOrFail();
        $other = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'name' => 'Other',
            'code' => 'OTH1',
        ]);
        $other->variants()->create([
            'company_id' => $this->company->id,
            'sku' => 'POP1-R-S',
            'name' => 'Squatter',
            'combination' => [],
            'combo_hash' => sha1('foreign'),
        ]);

        $this->expectException(VariantException::class);
        $this->expectExceptionMessage('already used by another product');

        $this->engine->sync($this->product);
    }

    public function test_two_options_with_the_same_token_produce_a_friendly_error(): void
    {
        // Red already carries code "R"; give Blue the same token.
        AttributeOption::query()
            ->where('product_attribute_id', $this->colour->id)
            ->where('value', 'Blue')
            ->update(['code' => 'R']);

        $this->expectException(VariantException::class);
        $this->expectExceptionMessage('same SKU');

        $this->engine->sync($this->product);
    }

    public function test_options_without_explicit_code_fall_back_to_value_slug_tokens(): void
    {
        $attribute = ProductAttribute::create([
            'company_id' => $this->company->id,
            'name' => 'Finish',
            'code' => 'FINISH',
            'data_type' => 'dropdown',
            'is_variant' => true,
        ]);
        AttributeOption::create(['product_attribute_id' => $attribute->id, 'value' => 'Stone Washed']);

        $token = $this->engine->skuFor($this->product, [
            $attribute->id => ['code' => 'FINISH', 'value' => 'Stone Washed'],
        ]);

        $this->assertSame('POP1-STONEWASHED', $token);
    }
}
