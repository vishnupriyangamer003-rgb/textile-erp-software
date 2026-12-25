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

namespace Tests\Feature\SuperAdmin;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SuperAdmin\XProductControl;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudioProductControlTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    private User $companyAdmin;

    private Company $company;

    private ProductType $productType;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create([
            'code' => 'ARV',
            'name' => 'Aarav Textiles',
            'is_active' => true,
        ]);

        $this->superAdmin = User::factory()->create([
            'company_id' => $this->company->id,
            'email' => 'sa@textileerp.test',
        ]);
        $this->superAdmin->assignRole('super-admin');

        $this->companyAdmin = User::factory()->create([
            'company_id' => $this->company->id,
            'email' => 'admin@textileerp.test',
        ]);
        $this->companyAdmin->assignRole('admin');

        $this->productType = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
            'is_active' => true,
        ]);

        $this->category = Category::create([
            'company_id' => $this->company->id,
            'product_type_id' => $this->productType->id,
            'code' => 'POP',
            'name' => 'Poplin',
            'is_active' => true,
        ]);
    }

    public function test_studio_products_tab_is_super_admin_only(): void
    {
        $this->actingAs($this->companyAdmin)
            ->get(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'products']))
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'products']))
            ->assertOk()
            ->assertSee('Product Catalog Controls')
            ->assertSee('Custom Product Builder');
    }

    public function test_product_controls_are_saved_audited_and_enforced_in_masters(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.products.controls.update', $this->company), [
                'allow_company_create' => '0',
                'allow_company_edit' => '1',
                'allow_company_delete' => '0',
                'allow_custom_products' => '1',
                'require_barcode' => '1',
                'require_category' => '1',
                'sku_prefix' => 'ARV-',
                'reason' => 'Lock creation and require barcode + category',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'products']));

        $control = XProductControl::where('company_id', $this->company->id)->firstOrFail();
        $this->assertFalse($control->allow_company_create);
        $this->assertTrue($control->allow_company_edit);
        $this->assertFalse($control->allow_company_delete);
        $this->assertTrue($control->require_barcode);
        $this->assertTrue($control->require_category);
        $this->assertSame('ARV-', $control->sku_prefix);

        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->company->id,
            'action' => 'product_controls_updated',
        ]);

        // Company admin sees notice & no New product button, and direct create/store is blocked.
        $this->actingAs($this->companyAdmin)
            ->get(route('masters.products.index'))
            ->assertOk()
            ->assertSee('Product catalog permissions are controlled by Platform Support')
            ->assertDontSee('New product');

        $this->actingAs($this->companyAdmin)
            ->post(route('masters.products.store'), [
                'product_type_id' => $this->productType->id,
                'category_id' => $this->category->id,
                'code' => 'ARV-001',
                'barcode' => '8901111222233',
                'name' => 'Blocked Product',
            ])
            ->assertRedirect(route('masters.products.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('products', ['code' => 'ARV-001']);
    }

    public function test_require_barcode_category_and_sku_prefix_validate_company_product_store(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.studio.products.controls.update', $this->company), [
                'allow_company_create' => '1',
                'allow_company_edit' => '1',
                'allow_company_delete' => '1',
                'allow_custom_products' => '1',
                'require_barcode' => '1',
                'require_category' => '1',
                'sku_prefix' => 'TX-',
                'reason' => 'Enforce strict product standards',
            ]);

        // Missing barcode, missing category, wrong prefix
        $this->actingAs($this->companyAdmin)
            ->post(route('masters.products.store'), [
                'product_type_id' => $this->productType->id,
                'code' => 'BAD1',
                'name' => 'Missing Rules Product',
            ])
            ->assertSessionHasErrors(['code', 'barcode', 'category_id']);

        // Valid with prefix, barcode, and category
        $this->actingAs($this->companyAdmin)
            ->post(route('masters.products.store'), [
                'product_type_id' => $this->productType->id,
                'category_id' => $this->category->id,
                'code' => 'TX-101',
                'barcode' => '8909999000011',
                'name' => 'Compliant Poplin',
            ])
            ->assertRedirect(route('masters.products.index'));

        $this->assertDatabaseHas('products', [
            'company_id' => $this->company->id,
            'code' => 'TX-101',
        ]);
    }

    public function test_super_admin_can_create_custom_product_and_toggle_status_from_studio(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.studio.products.store', $this->company), [
                'product_type_id' => $this->productType->id,
                'category_id' => $this->category->id,
                'code' => 'CUST-99',
                'barcode' => '8901234500099',
                'name' => 'Studio Custom Yarn 40s',
                'description' => 'Provisioned from Software Studio',
                'is_active' => '1',
                'reason' => 'Add custom buyer SKU',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'products']));

        $product = Product::where('company_id', $this->company->id)->where('code', 'CUST-99')->firstOrFail();
        $this->assertTrue($product->is_active);
        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->company->id,
            'control_area' => 'product_controls',
            'action' => 'custom_product_created',
        ]);

        // Toggle active -> inactive
        $this->actingAs($this->superAdmin)
            ->patch(route('superadmin.studio.products.toggle', [$this->company, $product]), [
                'reason' => 'Pause seasonal SKU',
            ])
            ->assertRedirect(route('superadmin.studio.show', ['company' => $this->company, 'tab' => 'products']));

        $this->assertFalse($product->fresh()->is_active);
    }
}
