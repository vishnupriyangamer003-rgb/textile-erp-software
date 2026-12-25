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
 * Product type master — PLAN Phase 2 tasks 2.6/2.7.
 */
class ProductTypeMasterTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['name' => 'Aarav Textiles', 'code' => 'PTA']);
        $this->companyB = Company::create(['name' => 'Bharat Mills', 'code' => 'PTB']);
    }

    private function userWithRole(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId ?? $this->companyA->id])->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_viewer_operator_and_admin_permissions_are_enforced(): void
    {
        $type = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Fabric']);

        $viewer = $this->userWithRole('viewer');
        $this->actingAs($viewer)->get('/masters/product-types')->assertOk();
        $this->actingAs($viewer)->get('/masters/product-types/create')->assertForbidden();
        $this->actingAs($viewer)->post('/masters/product-types', ['code' => 'YRN', 'name' => 'Yarn'])->assertForbidden();
        $this->actingAs($viewer)->put("/masters/product-types/{$type->id}", ['code' => 'FAB', 'name' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->delete("/masters/product-types/{$type->id}")->assertForbidden();

        $operator = $this->userWithRole('operator');
        $this->actingAs($operator)
            ->post('/masters/product-types', ['code' => 'yrn', 'name' => 'Yarn'])
            ->assertRedirect('/masters/product-types')
            ->assertSessionHas('success');
        $this->actingAs($operator)->delete("/masters/product-types/{$type->id}")->assertForbidden();
    }

    public function test_code_is_required_uppercased_and_unique_per_company(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/masters/product-types', ['name' => 'Missing Code'])
            ->assertSessionHasErrors('code');

        $this->actingAs($admin)->post('/masters/product-types', ['code' => 'fab', 'name' => 'Fabric'])
            ->assertSessionHasNoErrors();
        $this->assertSame('FAB', ProductType::firstOrFail()->code);

        $this->actingAs($admin)->post('/masters/product-types', ['code' => 'FAB', 'name' => 'Duplicate'])
            ->assertSessionHasErrors('code');

        $this->actingAs($admin)
            ->withSession(['current_company_id' => $this->companyB->id])
            ->post('/masters/product-types', ['code' => 'FAB', 'name' => 'Fabric B'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, ProductType::where('code', 'FAB')->count());
    }

    public function test_list_is_scoped_and_searchable_and_cross_company_urls_are_forbidden(): void
    {
        $admin = $this->userWithRole('admin');
        ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Woven Fabric']);
        ProductType::create(['company_id' => $this->companyA->id, 'code' => 'YRN', 'name' => 'Combed Yarn']);
        $foreign = ProductType::create(['company_id' => $this->companyB->id, 'code' => 'GAR', 'name' => 'Beta Garment']);

        $this->actingAs($admin)->get('/masters/product-types?q=Combed')
            ->assertOk()
            ->assertSee('Combed Yarn')
            ->assertDontSee('Woven Fabric')
            ->assertDontSee('Beta Garment');

        $this->actingAs($admin)->get("/masters/product-types/{$foreign->id}/edit")->assertForbidden();
        $this->actingAs($admin)->put("/masters/product-types/{$foreign->id}", ['code' => 'GAR', 'name' => 'Hack'])->assertForbidden();
        $this->actingAs($admin)->delete("/masters/product-types/{$foreign->id}")->assertForbidden();
    }

    public function test_deactivate_vs_delete_blocks_deleting_type_with_children(): void
    {
        $admin = $this->userWithRole('admin');
        $type = ProductType::create(['company_id' => $this->companyA->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $cat = Category::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $type->id,
            'code' => 'WVN',
            'name' => 'Woven',
        ]);
        $product = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $type->id,
            'category_id' => $cat->id,
            'code' => 'POP1',
            'name' => 'Poplin',
        ]);

        $this->actingAs($admin)->delete("/masters/product-types/{$type->id}")->assertSessionHas('error');
        $this->assertNotNull($type->fresh());

        $this->actingAs($admin)
            ->put("/masters/product-types/{$type->id}", ['code' => 'FAB', 'name' => 'Fabric', 'is_active' => '0'])
            ->assertSessionHas('success');
        $this->assertFalse($type->fresh()->is_active);

        $product->delete();
        $cat->delete();

        $this->actingAs($admin)->delete("/masters/product-types/{$type->id}")->assertSessionHas('success');
        $this->assertNull($type->fresh());
    }

    public function test_audit_rows_are_written_for_create_update_and_delete(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/masters/product-types', ['code' => 'DYE', 'name' => 'Dyes'])->assertSessionHasNoErrors();
        $type = ProductType::where('code', 'DYE')->firstOrFail();

        $this->actingAs($admin)->put("/masters/product-types/{$type->id}", ['code' => 'DYE', 'name' => 'Dyes & Chem'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->delete("/masters/product-types/{$type->id}")->assertSessionHas('success');

        $rows = AuditLog::query()->forModel($type)->get();
        $this->assertCount(3, $rows);
        $this->assertEqualsCanonicalizing(['created', 'updated', 'deleted'], $rows->pluck('action')->all());
        $this->assertSame('product_type', $rows->first()->auditable_type);
    }
}
