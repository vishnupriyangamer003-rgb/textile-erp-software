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

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Category master — tree breadcrumbs, cycle prevention, type locks, and delete guards.
 */
class CategoryMasterTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private ProductType $fabric;

    private ProductType $yarn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Aarav Textiles', 'code' => 'CTA']);
        $this->companyB = Company::create(['name' => 'Bharat Mills', 'code' => 'CTB']);
        $this->fabric = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->yarn = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'YRN', 'name' => 'Yarn']);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $this->companyA->id])->save();
        $user->assignRole('admin');

        return $user;
    }

    public function test_tree_breadcrumbs_render_and_filter_by_product_type_and_search(): void
    {
        $admin = $this->admin();
        $fibre = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'code' => 'FIB', 'name' => 'Fibre']);
        $cotton = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'parent_id' => $fibre->id, 'code' => 'COT', 'name' => 'Cotton']);
        Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'parent_id' => $cotton->id, 'code' => 'COTC', 'name' => 'Combed']);
        Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'WVN', 'name' => 'Woven']);

        $response = $this->actingAs($admin)->get("/masters/categories?product_type_id={$this->yarn->id}&q=Combed");

        $response->assertOk();
        $response->assertSee('Fibre → Cotton → Combed');
        $response->assertDontSee('Woven');
    }

    public function test_parent_must_share_company_and_product_type_and_cannot_create_cycles(): void
    {
        $admin = $this->admin();
        $foreignType = ProductType::create(['company_id' => $this->companyB->id, 'code' => 'FAB', 'name' => 'B Fabric']);
        $foreignCat = Category::create(['company_id' => $this->companyB->id, 'product_type_id' => $foreignType->id, 'code' => 'FCAT', 'name' => 'Foreign']);

        $root = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'code' => 'FIB', 'name' => 'Fibre']);
        $child = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'parent_id' => $root->id, 'code' => 'COT', 'name' => 'Cotton']);
        $grandchild = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'parent_id' => $child->id, 'code' => 'COTC', 'name' => 'Combed']);
        $fabricCat = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'WVN', 'name' => 'Woven']);

        // Cross-company parent rejected
        $this->actingAs($admin)->post('/masters/categories', [
            'product_type_id' => $this->yarn->id,
            'parent_id' => $foreignCat->id,
            'code' => 'X1',
            'name' => 'Cross Co',
        ])->assertSessionHasErrors('parent_id');

        // Different product type parent rejected
        $this->actingAs($admin)->post('/masters/categories', [
            'product_type_id' => $this->yarn->id,
            'parent_id' => $fabricCat->id,
            'code' => 'X2',
            'name' => 'Cross Type',
        ])->assertSessionHasErrors('parent_id');

        // Self-parenting rejected
        $this->actingAs($admin)->put("/masters/categories/{$root->id}", [
            'product_type_id' => $this->yarn->id,
            'parent_id' => $root->id,
            'code' => 'FIB',
            'name' => 'Fibre',
        ])->assertSessionHasErrors('parent_id');

        // Descendant re-parenting cycle rejected (root under grandchild)
        $this->actingAs($admin)->put("/masters/categories/{$root->id}", [
            'product_type_id' => $this->yarn->id,
            'parent_id' => $grandchild->id,
            'code' => 'FIB',
            'name' => 'Fibre',
        ])->assertSessionHasErrors('parent_id');
    }

    public function test_product_type_cannot_change_when_category_has_children_or_products(): void
    {
        $admin = $this->admin();
        $root = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'code' => 'FIB', 'name' => 'Fibre']);
        Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->yarn->id, 'parent_id' => $root->id, 'code' => 'COT', 'name' => 'Cotton']);

        $this->actingAs($admin)->put("/masters/categories/{$root->id}", [
            'product_type_id' => $this->fabric->id,
            'code' => 'FIB',
            'name' => 'Fibre',
        ])->assertSessionHasErrors('product_type_id');
    }

    public function test_deactivate_vs_delete_and_cross_company_isolation_and_audit(): void
    {
        $admin = $this->admin();
        $cat = Category::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'code' => 'WVN', 'name' => 'Woven']);
        $product = Product::create(['company_id' => $this->companyA->id, 'product_type_id' => $this->fabric->id, 'category_id' => $cat->id, 'code' => 'POP1', 'name' => 'Poplin']);

        $this->actingAs($admin)->delete("/masters/categories/{$cat->id}")->assertSessionHas('error');
        $this->assertNotNull($cat->fresh());

        $product->delete();
        $this->actingAs($admin)->delete("/masters/categories/{$cat->id}")->assertSessionHas('success');
        $this->assertNull($cat->fresh());

        $foreignType = ProductType::create(['company_id' => $this->companyB->id, 'code' => 'FAB', 'name' => 'B Fabric']);
        $foreign = Category::create(['company_id' => $this->companyB->id, 'product_type_id' => $foreignType->id, 'code' => 'FCAT', 'name' => 'Foreign']);

        $this->actingAs($admin)->get("/masters/categories/{$foreign->id}/edit")->assertForbidden();
        $this->actingAs($admin)->put("/masters/categories/{$foreign->id}", ['product_type_id' => $foreignType->id, 'code' => 'FCAT', 'name' => 'Hack'])->assertForbidden();
        $this->actingAs($admin)->delete("/masters/categories/{$foreign->id}")->assertForbidden();

        $rows = AuditLog::query()->forModel($cat)->get();
        $this->assertEqualsCanonicalizing(['created', 'deleted'], $rows->pluck('action')->all());
        $this->assertSame('category', $rows->first()->auditable_type);
    }
}
