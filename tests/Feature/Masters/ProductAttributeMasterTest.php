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
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Typed attribute master — 8 types, Value | CODE option parsing, variant/type
 * locks, and delete guards.
 */
class ProductAttributeMasterTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Aarav Textiles', 'code' => 'ATA']);
        $this->companyB = Company::create(['name' => 'Bharat Mills', 'code' => 'ATB']);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $this->companyA->id])->save();
        $user->assignRole('admin');

        return $user;
    }

    public function test_option_based_attribute_parses_value_and_sku_code_lines(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/masters/attributes', [
            'code' => 'colour',
            'name' => 'Colour',
            'data_type' => 'dropdown',
            'options_text' => "Dark Blue | DB\nRed | r\nWhite",
            'is_variant' => '1',
            'is_filterable' => '1',
            'is_active' => '1',
        ])->assertRedirect('/masters/attributes')->assertSessionHas('success');

        $attr = ProductAttribute::where('code', 'COLOUR')->firstOrFail();
        $this->assertTrue($attr->is_variant);
        $this->assertTrue($attr->is_filterable);

        $options = $attr->options()->get();
        $this->assertCount(3, $options);
        $this->assertSame('DB', $options->firstWhere('value', 'Dark Blue')->code);
        $this->assertSame('R', $options->firstWhere('value', 'Red')->code);
        $this->assertNull($options->firstWhere('value', 'White')->code);

        // Edit page formats back with Value | CODE
        $this->actingAs($admin)->get("/masters/attributes/{$attr->id}/edit")
            ->assertOk()
            ->assertSee('Dark Blue | DB')
            ->assertSee('White');
    }

    public function test_variant_and_option_rules_reject_invalid_configurations(): void
    {
        $admin = $this->admin();

        // Variant axis on measurement rejected
        $this->actingAs($admin)->post('/masters/attributes', [
            'code' => 'WIDTH',
            'name' => 'Width',
            'data_type' => 'measurement',
            'is_variant' => '1',
        ])->assertSessionHasErrors('is_variant');

        // Dropdown without options rejected
        $this->actingAs($admin)->post('/masters/attributes', [
            'code' => 'COLOUR',
            'name' => 'Colour',
            'data_type' => 'dropdown',
            'options_text' => '',
        ])->assertSessionHasErrors('options');

        // Duplicate option values rejected
        $this->actingAs($admin)->post('/masters/attributes', [
            'code' => 'COLOUR',
            'name' => 'Colour',
            'data_type' => 'dropdown',
            'options_text' => "Red | R\nRed | RD",
        ])->assertSessionHasErrors('options.1.value');

        // Duplicate option SKU codes rejected
        $this->actingAs($admin)->post('/masters/attributes', [
            'code' => 'COLOUR',
            'name' => 'Colour',
            'data_type' => 'dropdown',
            'options_text' => "Red | R\nRuby | R",
        ])->assertSessionHasErrors('options');
    }

    public function test_data_type_is_locked_and_delete_blocked_once_product_values_exist(): void
    {
        $admin = $this->admin();
        $type = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $product = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $type->id, 'code' => 'POP1', 'name' => 'Poplin']);

        $attr = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'COLOUR', 'name' => 'Colour', 'data_type' => 'dropdown']);
        AttributeOption::create(['product_attribute_id' => $attr->id, 'value' => 'Red', 'code' => 'R']);

        // Unused dropdown can switch to text and clean up options
        $this->actingAs($admin)->put("/masters/attributes/{$attr->id}", [
            'code' => 'COLOUR',
            'name' => 'Colour',
            'data_type' => 'text',
            'options_text' => '',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, AttributeOption::where('product_attribute_id', $attr->id)->count());

        // Once a product stores a value, data_type change & delete are both blocked
        ProductAttributeValue::create([
            'company_id' => $this->companyA->id,
            'product_id' => $product->id,
            'product_attribute_id' => $attr->id,
            'value' => 'Red',
        ]);

        $this->actingAs($admin)->put("/masters/attributes/{$attr->id}", [
            'code' => 'COLOUR',
            'name' => 'Colour',
            'data_type' => 'number',
        ])->assertSessionHasErrors('data_type');

        $this->actingAs($admin)->delete("/masters/attributes/{$attr->id}")->assertSessionHas('error');
        $this->assertNotNull($attr->fresh());
    }

    public function test_unused_attribute_deletes_cleanly_and_cross_company_is_forbidden(): void
    {
        $admin = $this->admin();
        $attr = ProductAttribute::create(['company_id' => $this->companyA->id, 'code' => 'GSM', 'name' => 'GSM', 'data_type' => 'measurement']);

        $this->actingAs($admin)->delete("/masters/attributes/{$attr->id}")->assertSessionHas('success');
        $this->assertNull($attr->fresh());

        $foreign = ProductAttribute::create(['company_id' => $this->companyB->id, 'code' => 'GSM', 'name' => 'B GSM', 'data_type' => 'measurement']);
        $this->actingAs($admin)->get("/masters/attributes/{$foreign->id}/edit")->assertForbidden();
        $this->actingAs($admin)->delete("/masters/attributes/{$foreign->id}")->assertForbidden();

        $rows = AuditLog::query()->forModel($attr)->get();
        $this->assertEqualsCanonicalizing(['created', 'deleted'], $rows->pluck('action')->all());
        $this->assertSame('product_attribute', $rows->first()->auditable_type);
    }
}
