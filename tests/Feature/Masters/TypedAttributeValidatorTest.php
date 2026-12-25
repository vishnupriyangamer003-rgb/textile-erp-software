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
use App\Support\Masters\TypedAttributeValidator;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\In;
use Tests\TestCase;

/**
 * Typed-attribute validation service (PLAN Phase 2, task 2.3).
 * Every one of the eight data types gets a pass and a fail path, plus the
 * cross-cutting rules: required, unknown code, inactive attribute.
 */
class TypedAttributeValidatorTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private TypedAttributeValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Typed Mills', 'code' => 'TYP']);
        $type = ProductType::create(['company_id' => $this->company->id, 'name' => 'Fabric', 'code' => 'FAB']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'name' => 'Cotton Poplin',
            'code' => 'POP1',
        ]);
        $this->validator = new TypedAttributeValidator;
    }

    private function attribute(string $code, string $type, array $extra = []): ProductAttribute
    {
        return ProductAttribute::create(array_merge([
            'company_id' => $this->company->id,
            'name' => ucfirst($code),
            'code' => $code,
            'data_type' => $type,
        ], $extra));
    }

    private function withOptions(ProductAttribute $attribute, string ...$values): void
    {
        foreach ($values as $value) {
            AttributeOption::create(['product_attribute_id' => $attribute->id, 'value' => $value]);
        }
    }

    // ------------------------------------------------------------ happy path

    public function test_all_eight_types_pass_and_normalize_to_storage_shape(): void
    {
        $this->attribute('notes', 'text');
        $this->attribute('pieces', 'number');
        $this->attribute('price', 'decimal');
        $this->attribute('width', 'measurement');
        $colour = $this->attribute('colour', 'dropdown');
        $sizes = $this->attribute('sizes', 'multiselect');
        $this->attribute('sale', 'bool');
        $this->attribute('launched', 'date');

        $this->withOptions($colour, 'Red', 'Blue');
        $this->withOptions($sizes, 'S', 'M', 'L');

        $result = $this->validator->validate($this->product, [
            'notes' => '  Combed cotton, 40s  ',
            'pieces' => '120',
            'price' => '12.500000',
            'width' => '114.5',
            'colour' => 'Blue',
            'sizes' => ['S', 'M', 'S'],
            'sale' => 'true',
            'launched' => '2026-03-07',
        ]);

        $this->assertTrue($result->passes(), json_encode($result->errors()));
        $this->assertSame([], $result->errors());
        $this->assertNull($result->firstError());

        $byAttribute = $result->normalized();

        $id = fn (string $code): int => ProductAttribute::where('code', $code)->first()->id;

        $this->assertSame('Combed cotton, 40s', $byAttribute[$id('notes')]['value']);
        $this->assertSame('120', $byAttribute[$id('pieces')]['value']);
        $this->assertSame(120.0, $byAttribute[$id('pieces')]['value_num']);
        $this->assertSame('12.5', $byAttribute[$id('price')]['value'], 'no float noise in stored text');
        $this->assertSame(12.5, $byAttribute[$id('price')]['value_num']);
        $this->assertSame('114.5', $byAttribute[$id('width')]['value']);
        $this->assertSame('Blue', $byAttribute[$id('colour')]['value']);
        $this->assertSame('["S","M"]', $byAttribute[$id('sizes')]['value'], 'multiselect is JSON + deduped');
        $this->assertSame('1', $byAttribute[$id('sale')]['value'], 'bool canonicalises to 1/0');
        $this->assertSame('2026-03-07', $byAttribute[$id('launched')]['value'], 'date canonicalised to Y-m-d');
        $this->assertNull($byAttribute[$id('colour')]['value_num']);
    }

    // ------------------------------------------------------------- type fails

    public function test_number_rejects_fractional_input(): void
    {
        $this->attribute('pieces', 'number');

        $result = $this->validator->validate($this->product, ['pieces' => '12.5']);

        $this->assertTrue($result->fails());
        $this->assertStringContainsString('whole number', $result->errors()['pieces']);
        $this->assertSame([], $result->normalized());
    }

    public function test_decimal_and_measurement_reject_non_numeric_and_negative(): void
    {
        $this->attribute('price', 'decimal');
        $this->attribute('width', 'measurement');

        $result = $this->validator->validate($this->product, ['price' => 'abc', 'width' => '-5']);

        $this->assertTrue($result->fails());
        $this->assertStringContainsString('must be a number', $result->errors()['price']);
        $this->assertStringContainsString('cannot be negative', $result->errors()['width']);
    }

    public function test_dropdown_rejects_value_outside_the_option_list(): void
    {
        $colour = $this->attribute('colour', 'dropdown');
        $this->withOptions($colour, 'Red', 'Blue');

        $result = $this->validator->validate($this->product, ['colour' => 'Green']);

        $this->assertTrue($result->fails());
        $this->assertStringContainsString('not an allowed option', $result->errors()['colour']);
        $this->assertStringContainsString('Red', $result->errors()['colour'], 'message lists the options');
    }

    public function test_multiselect_rejects_scalar_and_unknown_entries(): void
    {
        $sizes = $this->attribute('sizes', 'multiselect');
        $this->withOptions($sizes, 'S', 'M');

        $scalar = $this->validator->validate($this->product, ['sizes' => 'S']);
        $this->assertStringContainsString('list', $scalar->errors()['sizes']);

        $unknown = $this->validator->validate($this->product, ['sizes' => ['S', 'XL']]);
        $this->assertStringContainsString('XL', $unknown->errors()['sizes']);
        $this->assertSame([], $unknown->normalized());
    }

    public function test_bool_rejects_garbage_and_date_rejects_impossible_dates(): void
    {
        $this->attribute('sale', 'bool');
        $this->attribute('launched', 'date');

        $result = $this->validator->validate($this->product, [
            'sale' => 'maybe',
            'launched' => '2026-02-30',
        ]);

        $this->assertTrue($result->fails());
        $this->assertStringContainsString('true or false', $result->errors()['sale']);
        $this->assertStringContainsString('not a valid date', $result->errors()['launched'], '2026-02-30 must not roll over to March');
    }

    public function test_text_rejects_non_scalar_input(): void
    {
        $this->attribute('notes', 'text');

        $result = $this->validator->validate($this->product, ['notes' => ['a', 'b']]);

        $this->assertStringContainsString('must be text', $result->errors()['notes']);
    }

    // ----------------------------------------------------- cross-cutting rules

    public function test_required_attribute_must_be_present_optional_may_be_skipped(): void
    {
        $this->attribute('colour', 'dropdown', ['is_required' => true]);
        $this->attribute('notes', 'text', ['is_required' => false]);

        $result = $this->validator->validate($this->product, []);

        $this->assertTrue($result->fails());
        $this->assertArrayHasKey('colour', $result->errors());
        $this->assertArrayNotHasKey('notes', $result->errors(), 'optional attributes stay silent when absent');
        $this->assertStringContainsString('required', $result->errors()['colour']);
    }

    public function test_unknown_attribute_codes_are_rejected_not_ignored(): void
    {
        $result = $this->validator->validate($this->product, ['nope' => 'value']);

        $this->assertTrue($result->fails());
        $this->assertStringContainsString('Unknown attribute [nope]', $result->errors()['nope']);
    }

    public function test_inactive_attributes_cannot_be_written(): void
    {
        $this->attribute('colour', 'dropdown', ['is_active' => false]);
        $colour = ProductAttribute::where('code', 'colour')->firstOrFail();
        $this->withOptions($colour, 'Red');

        $result = $this->validator->validate($this->product, ['colour' => 'Red']);

        $this->assertTrue($result->fails());
        $this->assertStringContainsString('inactive', $result->errors()['colour']);
    }

    public function test_attributes_of_another_company_are_not_applied(): void
    {
        $other = Company::create(['name' => 'Rival Mills', 'code' => 'RVL']);
        $otherType = ProductType::create(['company_id' => $other->id, 'name' => 'Yarn', 'code' => 'YRN']);
        $this->attribute('colour', 'dropdown'); // belongs to $this->company

        $foreignProduct = Product::create([
            'company_id' => $other->id,
            'product_type_id' => $otherType->id,
            'name' => 'Foreign',
            'code' => 'FOR1',
        ]);
        $result = $this->validator->validate($foreignProduct, ['colour' => 'anything']);

        $this->assertArrayHasKey('colour', $result->errors(), 'foreign attribute codes are unknown here');
        $this->assertStringContainsString('Unknown attribute', $result->errors()['colour']);
    }

    // --------------------------------------------------------- laravel rules

    public function test_laravel_rules_mirror_the_service_for_form_requests(): void
    {
        $this->attribute('colour', 'dropdown', ['is_required' => true]);
        $colour = ProductAttribute::where('code', 'colour')->firstOrFail();
        $this->withOptions($colour, 'Red', 'Blue');
        $this->attribute('price', 'decimal');

        $rules = $this->validator->laravelRules($this->company->id);

        $this->assertSame('required', $rules['attributes.colour'][0]);
        $this->assertInstanceOf(In::class, $rules['attributes.colour'][1], 'dropdown must be constrained to its options');
        $this->assertContains('nullable', $rules['attributes.price']);
        $this->assertContains('numeric', $rules['attributes.price']);

        $validator = Validator::make(
            ['attributes' => ['colour' => 'Green']],
            ['attributes.colour' => $rules['attributes.colour']],
        );

        $this->assertTrue($validator->fails(), 'dropdown must be constrained to its options in Laravel rules too');
    }

    public function test_first_error_returns_the_most_useful_flash_message(): void
    {
        $this->attribute('colour', 'dropdown', ['is_required' => true]);

        $result = $this->validator->validate($this->product, ['colour' => '']);

        $this->assertNotNull($result->firstError());
        $this->assertSame($result->errors()['colour'], $result->firstError());
    }
}
