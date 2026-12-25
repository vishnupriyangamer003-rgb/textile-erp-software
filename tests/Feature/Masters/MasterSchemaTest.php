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
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\ProductVariant;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master schema contract (PLAN Phase 2, task 2.2):
 * hierarchy, company-scoped uniqueness, typed attribute metadata, and the
 * deactivate-vs-delete guards exposed by the models.
 */
class MasterSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private ProductType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Mills', 'code' => 'AAA']);
        $this->companyB = Company::create(['name' => 'Beta Mills', 'code' => 'BBB']);
        $this->type = ProductType::create(['company_id' => $this->companyA->id, 'name' => 'Fabric', 'code' => 'FAB']);
    }

    // -------------------------------------------------------- company scoping

    public function test_codes_are_unique_per_company_not_globally(): void
    {
        // setUp() already created FAB inside company A
        $this->expectException(QueryException::class);

        ProductType::create(['company_id' => $this->companyA->id, 'name' => 'Fabric again', 'code' => 'FAB']);
    }

    public function test_same_code_may_exist_in_another_company(): void
    {
        ProductType::create(['company_id' => $this->companyB->id, 'name' => 'Fabric', 'code' => 'FAB']);

        $this->assertSame(2, ProductType::where('code', 'FAB')->count());
    }

    public function test_for_company_scope_never_matches_everything_when_scope_is_null(): void
    {
        $this->assertSame(0, ProductType::forCompany(null)->count());
        $this->assertSame(1, ProductType::forCompany($this->companyA->id)->count());
    }

    // ------------------------------------------------------------- hierarchy

    public function test_full_hierarchy_links_type_category_product_and_variant(): void
    {
        $category = Category::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'Cotton',
            'code' => 'COT',
        ]);

        $child = Category::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'parent_id' => $category->id,
            'name' => 'Combed',
            'code' => 'COTC',
        ]);

        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'category_id' => $child->id,
            'name' => 'Cotton Poplin',
            'code' => 'POP1',
        ]);

        $this->assertSame('Cotton → Combed', $child->path());
        $this->assertTrue($child->is($category->children()->first()));
        $this->assertTrue($product->is($child->products()->first()));
        $this->assertTrue($this->type->products()->pluck('id')->contains($product->id));
    }

    public function test_product_barcode_is_unique_per_company(): void
    {
        Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'A',
            'code' => 'A1',
            'barcode' => '1111',
        ]);

        $this->expectException(QueryException::class);

        Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'B',
            'code' => 'B1',
            'barcode' => '1111',
        ]);
    }

    public function test_deleting_a_company_cascades_to_its_masters(): void
    {
        Category::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'Cotton',
            'code' => 'COT',
        ]);

        $this->companyA->delete();

        $this->assertSame(0, ProductType::count());
        $this->assertSame(0, Category::count());
        $this->assertSame(1, Company::count(), 'other companies are untouched');
    }

    // ------------------------------------------------------ attribute typing

    public function test_attribute_metadata_declares_variant_and_option_rules(): void
    {
        $colour = ProductAttribute::create([
            'company_id' => $this->companyA->id,
            'name' => 'Colour',
            'code' => 'COLOUR',
            'data_type' => 'dropdown',
            'is_variant' => true,
        ]);

        $width = ProductAttribute::create([
            'company_id' => $this->companyA->id,
            'name' => 'Width',
            'code' => 'WIDTH',
            'data_type' => 'measurement',
            'unit_hint' => 'cm',
            'is_variant' => true,
        ]);

        $this->assertTrue($colour->usesOptions());
        $this->assertTrue($colour->canDefineVariants(), 'dropdown + is_variant = valid variant axis');

        $this->assertFalse($width->usesOptions());
        $this->assertFalse($width->canDefineVariants(), 'measurement cannot define a variant axis');
        $this->assertTrue($width->isNumeric());

        $this->assertSame(ProductAttribute::TYPES, ['text', 'number', 'decimal', 'dropdown', 'multiselect', 'bool', 'date', 'measurement']);
    }

    public function test_options_are_unique_per_attribute_and_carry_sku_tokens(): void
    {
        $colour = ProductAttribute::create([
            'company_id' => $this->companyA->id,
            'name' => 'Colour',
            'code' => 'COLOUR',
            'data_type' => 'dropdown',
        ]);

        $option = AttributeOption::create(['product_attribute_id' => $colour->id, 'value' => 'Dark Blue', 'code' => 'DB']);
        AttributeOption::create(['product_attribute_id' => $colour->id, 'value' => 'Red']);

        $this->assertSame('DB', $option->skuToken());

        $red = $colour->options()->where('value', 'Red')->first();
        $this->assertSame('RED', $red->skuToken(), 'slug fallback must be SKU-safe');

        $this->expectException(QueryException::class);
        AttributeOption::create(['product_attribute_id' => $colour->id, 'value' => 'Dark Blue']);
    }

    public function test_one_value_per_product_and_attribute(): void
    {
        $colour = ProductAttribute::create([
            'company_id' => $this->companyA->id,
            'name' => 'Colour',
            'code' => 'COLOUR',
            'data_type' => 'dropdown',
        ]);

        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'Shirt',
            'code' => 'SH1',
        ]);

        ProductAttributeValue::create([
            'company_id' => $this->companyA->id,
            'product_id' => $product->id,
            'product_attribute_id' => $colour->id,
            'value' => 'Red',
        ]);

        $this->expectException(QueryException::class);

        ProductAttributeValue::create([
            'company_id' => $this->companyA->id,
            'product_id' => $product->id,
            'product_attribute_id' => $colour->id,
            'value' => 'Blue',
        ]);
    }

    // ------------------------------------------------------- variant identity

    public function test_variant_combo_and_sku_are_guarded_by_unique_keys(): void
    {
        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'Shirt',
            'code' => 'SH1',
        ]);

        ProductVariant::create([
            'company_id' => $this->companyA->id,
            'product_id' => $product->id,
            'sku' => 'SH1-RED',
            'name' => 'Shirt — Red',
            'combination' => ['1' => 'Red'],
            'combo_hash' => sha1('1|Red'),
        ]);

        // same combination again → rejected
        try {
            ProductVariant::create([
                'company_id' => $this->companyA->id,
                'product_id' => $product->id,
                'sku' => 'SH1-RED-2',
                'name' => 'Shirt — Red (dup)',
                'combination' => ['1' => 'Red'],
                'combo_hash' => sha1('1|Red'),
            ]);
            $this->fail('duplicate combination must be rejected by the unique key');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        // same SKU in another product of the same company → rejected (company-wide SKU)
        $other = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'Trousers',
            'code' => 'TR1',
        ]);

        $this->expectException(QueryException::class);

        ProductVariant::create([
            'company_id' => $this->companyA->id,
            'product_id' => $other->id,
            'sku' => 'SH1-RED',
            'name' => 'Clash',
            'combination' => ['2' => 'Blue'],
            'combo_hash' => sha1('2|Blue'),
        ]);
    }

    // --------------------------------------------------------- delete rules

    public function test_parents_report_children_so_controllers_can_block_deletes(): void
    {
        $category = Category::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'name' => 'Cotton',
            'code' => 'COT',
        ]);

        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->type->id,
            'category_id' => $category->id,
            'name' => 'Poplin',
            'code' => 'POP',
        ]);

        $this->assertTrue($this->type->hasChildren(), 'type with category + product');
        $this->assertTrue($category->hasChildren(), 'category with product');
        $this->assertFalse($product->hasChildren(), 'leaf product');
    }
}
