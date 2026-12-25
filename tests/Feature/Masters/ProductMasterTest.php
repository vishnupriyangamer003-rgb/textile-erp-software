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
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Product & variant masters — CRUD, all 8 typed attribute inputs, filterable
 * search, auto-sync + manual + inline variant editing, SKU/barcode scope.
 */
class ProductMasterTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private ProductType $fabric;

    private ProductType $yarn;

    private Category $poplinCat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Aarav Textiles', 'code' => 'PRA']);
        $this->companyB = Company::create(['name' => 'Bharat Mills', 'code' => 'PRB']);
        $this->fabric = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->yarn = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'YRN', 'name' => 'Yarn']);
        $this->poplinCat = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'POP', 'name' => 'Poplin']);
    }

    private function userWithRole(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId ?? $this->companyA->id])->save();
        $user->assignRole($role);

        return $user;
    }

    /** @return array<string, ProductAttribute> */
    private function seedAllEightAttributes(): array
    {
        $colour = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'COLOUR', 'name' => 'Colour', 'data_type' => 'dropdown', 'is_variant' => true, 'is_filterable' => true]);
        AttributeOption::create(['product_attribute_id' => $colour->id, 'value' => 'Dark Blue', 'code' => 'DB']);
        AttributeOption::create(['product_attribute_id' => $colour->id, 'value' => 'Red', 'code' => 'R']);

        $size = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'SIZE', 'name' => 'Size', 'data_type' => 'dropdown', 'is_variant' => true]);
        AttributeOption::create(['product_attribute_id' => $size->id, 'value' => 'Small', 'code' => 'S']);
        AttributeOption::create(['product_attribute_id' => $size->id, 'value' => 'Large', 'code' => 'L']);

        $finish = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'FINISH', 'name' => 'Finish', 'data_type' => 'multiselect', 'is_filterable' => true]);
        AttributeOption::create(['product_attribute_id' => $finish->id, 'value' => 'Mercerized']);
        AttributeOption::create(['product_attribute_id' => $finish->id, 'value' => 'Sanforized']);

        $gsm = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'GSM', 'name' => 'GSM', 'data_type' => 'measurement', 'unit_hint' => 'g/m²', 'is_filterable' => true, 'is_required' => true]);
        $width = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'WIDTH', 'name' => 'Width', 'data_type' => 'decimal']);
        $ends = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'ENDS', 'name' => 'Ends', 'data_type' => 'number']);
        $wash = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'WASH', 'name' => 'Washable', 'data_type' => 'bool', 'is_filterable' => true]);
        $launched = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'LAUNCHED', 'name' => 'Launched', 'data_type' => 'date']);
        $note = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'NOTE', 'name' => 'Note', 'data_type' => 'text']);

        return compact('colour', 'size', 'finish', 'gsm', 'width', 'ends', 'wash', 'launched', 'note');
    }

    public function test_all_eight_typed_attributes_validate_and_persist_through_product_form(): void
    {
        $admin = $this->userWithRole('admin');
        $attrs = $this->seedAllEightAttributes();

        // Missing required GSM + invalid date rejected
        $this->actingAs($admin)->post('/masters/products', [
            'product_type_id' => $this->fabric->id,
            'category_id' => $this->poplinCat->id,
            'code' => 'POP1',
            'name' => 'Poplin',
            'attributes' => [
                'LAUNCHED' => '2026-02-30',
            ],
        ])->assertSessionHasErrors(['attributes.GSM', 'attributes.LAUNCHED']);

        // Valid full payload succeeds
        $this->actingAs($admin)->post('/masters/products', [
            'product_type_id' => $this->fabric->id,
            'category_id' => $this->poplinCat->id,
            'code' => 'pop1',
            'barcode' => '8901111222233',
            'name' => 'Cotton Poplin 40s',
            'attributes' => [
                'COLOUR' => 'Dark Blue',
                'FINISH' => ['Mercerized', 'Sanforized'],
                'GSM' => '135.50',
                'WIDTH' => '114.25',
                'ENDS' => '120',
                'WASH' => '1',
                'LAUNCHED' => '2026-11-01',
                'NOTE' => '  Combed finish  ',
            ],
        ])->assertRedirect('/masters/products')->assertSessionHas('success');

        $product = Product::where('code', 'POP1')->firstOrFail();
        $values = $product->attributeValues()->get()->keyBy('product_attribute_id');

        $this->assertSame('135.5', $values[$attrs['gsm']->id]->value);
        $this->assertSame(135.5, $values[$attrs['gsm']->id]->value_num);
        $this->assertSame('["Mercerized","Sanforized"]', $values[$attrs['finish']->id]->value);
        $this->assertSame('1', $values[$attrs['wash']->id]->value);
        $this->assertSame('Combed finish', $values[$attrs['note']->id]->value);
    }

    public function test_inactive_historical_attribute_values_are_preserved_when_product_is_updated(): void
    {
        $admin = $this->userWithRole('admin');
        $legacy = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'LEGACY', 'name' => 'Legacy Code', 'data_type' => 'text', 'is_active' => true]);
        $activeNote = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'NOTE', 'name' => 'Note', 'data_type' => 'text', 'is_active' => true]);

        $product = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'POP1', 'name' => 'Poplin']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $product->id, 'product_attribute_id' => $legacy->id, 'value' => 'OLD-VAL']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $product->id, 'product_attribute_id' => $activeNote->id, 'value' => 'Keep me']);

        // Deactivate LEGACY attribute, then edit product and clear active NOTE
        $legacy->update(['is_active' => false]);

        $this->actingAs($admin)->get("/masters/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('OLD-VAL');

        $this->actingAs($admin)->put("/masters/products/{$product->id}", [
            'product_type_id' => $this->fabric->id,
            'code' => 'POP1',
            'name' => 'Poplin Updated',
            'attributes' => ['NOTE' => ''],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_attribute_values', [
            'product_id' => $product->id,
            'product_attribute_id' => $legacy->id,
            'value' => 'OLD-VAL',
        ]);
        $this->assertDatabaseMissing('product_attribute_values', [
            'product_id' => $product->id,
            'product_attribute_id' => $activeNote->id,
        ]);
    }

    public function test_product_index_filters_by_type_category_and_filterable_attributes(): void
    {
        $admin = $this->userWithRole('admin');
        $attrs = $this->seedAllEightAttributes();

        $poplin = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'category_id' => $this->poplinCat->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $poplin->id, 'product_attribute_id' => $attrs['colour']->id, 'value' => 'Dark Blue']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $poplin->id, 'product_attribute_id' => $attrs['finish']->id, 'value' => '["Mercerized"]']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $poplin->id, 'product_attribute_id' => $attrs['gsm']->id, 'value' => '135', 'value_num' => 135.0]);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $poplin->id, 'product_attribute_id' => $attrs['wash']->id, 'value' => '1']);

        $yarnItem = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'code' => 'YRN1', 'name' => 'Combed Yarn']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $yarnItem->id, 'product_attribute_id' => $attrs['colour']->id, 'value' => 'Red']);
        ProductAttributeValue::create(['company_id' => $this->companyA->id, 'product_id' => $yarnItem->id, 'product_attribute_id' => $attrs['wash']->id, 'value' => '0']);

        $this->actingAs($admin)
            ->get('/masters/products?attr[COLOUR]=Dark+Blue&attr[FINISH]=Mercerized&attr[GSM]=135&attr[WASH]=1')
            ->assertOk()
            ->assertSee('Cotton Poplin')
            ->assertDontSee('Combed Yarn');
    }

    public function test_variant_sync_manual_creation_and_inline_editing_enforce_uniqueness(): void
    {
        $admin = $this->userWithRole('admin');
        $attrs = $this->seedAllEightAttributes();

        $poplin = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);

        // 1. Sync variants → 2 colours × 2 sizes = 4 SKUs
        $this->actingAs($admin)->post("/masters/products/{$poplin->id}/variants")
            ->assertSessionHas('success');
        $this->assertSame(4, $poplin->variants()->count());
        $variant = ProductVariant::where('sku', 'POP1-DB-S')->firstOrFail();

        // 2. Manual add of an already-synced combination → rejected as duplicate combo
        $this->actingAs($admin)->post("/masters/products/{$poplin->id}/variants/manual", [
            'axes' => [
                $attrs['colour']->id => 'Dark Blue',
                $attrs['size']->id => 'Small',
            ],
            'sku' => 'POP1-NEW-1',
        ])->assertSessionHasErrors('axes');

        // 3. Add a new option, then create that combination manually + validate SKU uniqueness
        AttributeOption::create(['product_attribute_id' => $attrs['colour']->id, 'value' => 'Green', 'code' => 'G']);

        // Duplicate SKU rejected
        $this->actingAs($admin)->post("/masters/products/{$poplin->id}/variants/manual", [
            'axes' => [
                $attrs['colour']->id => 'Green',
                $attrs['size']->id => 'Small',
            ],
            'sku' => 'POP1-DB-S',
        ])->assertSessionHasErrors('sku');

        // Valid manual add succeeds
        $this->actingAs($admin)->post("/masters/products/{$poplin->id}/variants/manual", [
            'axes' => [
                $attrs['colour']->id => 'Green',
                $attrs['size']->id => 'Small',
            ],
            'sku' => 'POP1-G-S',
            'barcode' => '8909999000011',
        ])->assertSessionHas('success');

        $green = ProductVariant::where('sku', 'POP1-G-S')->firstOrFail();

        // 4. Inline edit: duplicate barcode rejected, valid barcode + deactivate succeeds
        $this->actingAs($admin)->put("/masters/products/{$poplin->id}/variants/{$variant->id}", [
            'sku' => 'POP1-DB-S',
            'barcode' => '8909999000011',
            'name' => $variant->name,
            'is_active' => '1',
        ])->assertSessionHasErrors('barcode');

        $this->actingAs($admin)->put("/masters/products/{$poplin->id}/variants/{$variant->id}", [
            'sku' => 'POP1-DB-S',
            'barcode' => '8909999000022',
            'name' => 'Poplin DB Small Custom',
            'is_active' => '0',
        ])->assertSessionHas('success');

        $this->assertSame('8909999000022', $variant->fresh()->barcode);
        $this->assertFalse($variant->fresh()->is_active);
        $this->assertNotNull($green->fresh());

        // 5. Deleting a product with variants is blocked
        $this->actingAs($admin)->delete("/masters/products/{$poplin->id}")->assertSessionHas('error');
        $this->assertNotNull($poplin->fresh());
    }

    public function test_product_and_variant_scope_cross_company_isolation_and_audit(): void
    {
        $admin = $this->userWithRole('admin');
        $foreignType = ProductType::create(['company_id' => $this->companyB->id, 'code' => 'FAB', 'name' => 'B Fabric']);
        $foreignCat = Category::create(['company_id' => $this->companyB->id, 'product_type_id' => $foreignType->id, 'code' => 'BCAT', 'name' => 'B Cat']);
        $foreignProduct = Product::create(['company_id' => $this->companyB->id, 'product_type_id' => $foreignType->id, 'code' => 'FP1', 'name' => 'Foreign', 'barcode' => '7777']);

        // Same code + barcode allowed in company A
        $this->actingAs($admin)->post('/masters/products', [
            'product_type_id' => $this->fabric->id,
            'code' => 'FP1',
            'barcode' => '7777',
            'name' => 'Alpha Copy',
        ])->assertSessionHasNoErrors();

        // Cross-company category/type rejected
        $this->actingAs($admin)->post('/masters/products', [
            'product_type_id' => $this->fabric->id,
            'category_id' => $foreignCat->id,
            'code' => 'BAD1',
            'name' => 'Bad Cat',
        ])->assertSessionHasErrors('category_id');

        // Cross-company product & variant endpoints return 403; mismatched same-company variant returns 404
        $foreignVariant = ProductVariant::create([
            'company_id' => $this->companyB->id,
            'product_id' => $foreignProduct->id,
            'sku' => 'FP1-V1',
            'name' => 'Foreign Variant',
            'combination' => [],
            'combo_hash' => sha1('fv1'),
        ]);
        $local = Product::where('company_id', $this->companyA->id)->where('code', 'FP1')->firstOrFail();
        $otherLocal = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'OTH1', 'name' => 'Other Local']);
        $otherLocalVariant = ProductVariant::create([
            'company_id' => $this->companyA->id,
            'product_id' => $otherLocal->id,
            'sku' => 'OTH1-V1',
            'name' => 'Other Variant',
            'combination' => [],
            'combo_hash' => sha1('ov1'),
        ]);

        $this->actingAs($admin)->get("/masters/products/{$foreignProduct->id}/edit")->assertForbidden();
        $this->actingAs($admin)->post("/masters/products/{$foreignProduct->id}/variants")->assertForbidden();
        $this->actingAs($admin)->post("/masters/products/{$foreignProduct->id}/variants/manual", ['sku' => 'X', 'name' => 'X'])->assertForbidden();
        $this->actingAs($admin)->put("/masters/products/{$foreignProduct->id}/variants/{$foreignVariant->id}", ['sku' => 'X', 'name' => 'X'])->assertForbidden();
        $this->actingAs($admin)->put("/masters/products/{$local->id}/variants/{$foreignVariant->id}", ['sku' => 'X', 'name' => 'X'])->assertForbidden();
        $this->actingAs($admin)->put("/masters/products/{$local->id}/variants/{$otherLocalVariant->id}", ['sku' => 'X', 'name' => 'X'])->assertNotFound();
        $this->actingAs($admin)->delete("/masters/products/{$foreignProduct->id}")->assertForbidden();

        // Leaf product deletes cleanly and audits
        $this->actingAs($admin)->delete("/masters/products/{$local->id}")->assertSessionHas('success');
        $this->assertNull($local->fresh());

        $rows = AuditLog::query()->forModel($local)->get();
        $this->assertEqualsCanonicalizing(['created', 'deleted'], $rows->pluck('action')->all());
        $this->assertSame('product', $rows->first()->auditable_type);
    }

    public function test_navigation_tabs_and_sidebar_active_state_are_rendered(): void
    {
        $admin = $this->userWithRole('admin');

        $response = $this->actingAs($admin)->get('/masters/products');

        $response->assertOk()
            ->assertSee('nav-item is-active')
            ->assertSee(route('masters.products.index'), false)
            ->assertSee(route('masters.product-types.index'), false)
            ->assertSee(route('masters.categories.index'), false)
            ->assertSee(route('masters.attributes.index'), false)
            ->assertSee(route('masters.suppliers.index'), false)
            ->assertSee(route('masters.customers.index'), false);
    }
}
