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

namespace Tests\Feature\Purchase;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Purchase Order HTTP CRUD, workflow transitions, authz, and product default
 * destination UI (Milestone 5.4).
 */
class PurchaseOrderUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Department $department;

    private Supplier $supplier;

    private Product $yarn;

    private Product $fabric;

    private ProductVariant $fabricBlue;

    private Godown $main;

    private Location $rackA1;

    private Unit $kg;

    private Unit $m;

    private Unit $bale;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->branch = Branch::create(['company_id' => $this->company->id, 'name' => 'Main Unit', 'code' => 'MU1']);
        $this->department = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'Weaving',
            'code' => 'WEAV',
        ]);
        $this->supplier = Supplier::create(['company_id' => $this->company->id, 'code' => 'SUP-1', 'name' => 'Kovai Spinners']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'GEN', 'name' => 'General']);
        $this->yarn = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'COM40', 'name' => 'Combed 40s Yarn']);
        $this->fabric = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);
        $this->fabricBlue = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'sku' => 'POP1-BLUE',
            'name' => 'Poplin Blue',
            'combination' => [],
            'combo_hash' => sha1('pop1-blue'),
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->rackA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-01', 'name' => 'Rack A1']);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();
        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->bale = Unit::where('code', 'BALE')->firstOrFail();
    }

    private function userWithRole(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId ?? $this->company->id])->save();
        $user->assignRole($role);

        return $user;
    }

    /** @return array<string, mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'supplier_id' => $this->supplier->id,
            'branch_id' => $this->branch->id,
            'order_date' => '2026-12-06',
            'expected_date' => '2026-12-15',
            'reference' => 'REQ-100',
            'notes' => 'Deliver in two lots',
            'items' => [
                [
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'ordered_quantity' => 100,
                    'target_godown_id' => $this->main->id,
                    'target_location_id' => $this->rackA1->id,
                    'target_department_id' => $this->department->id,
                    'specifications' => 'Combed 40s',
                ],
                [
                    'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                    'product_id' => $this->fabric->id,
                    'product_variant_id' => $this->fabricBlue->id,
                    'unit_id' => $this->m->id,
                    'ordered_quantity' => 250,
                ],
            ],
        ], $overrides);
    }

    public function test_guest_redirect_viewer_readonly_and_sidebar_live_link(): void
    {
        $this->get('/purchase/orders')->assertRedirect('/login');
        $this->get('/purchase/orders/create')->assertRedirect('/login');

        $viewer = $this->userWithRole('viewer');
        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('href="'.route('purchase.orders.index').'"', false);

        $this->actingAs($viewer)->get('/purchase/orders')->assertOk();
        $this->actingAs($viewer)->get('/purchase/orders/create')->assertForbidden();
        $this->actingAs($viewer)->post('/purchase/orders', $this->validPayload())->assertForbidden();
    }

    public function test_operator_creates_edits_submits_and_manager_approves_closes_and_cancels(): void
    {
        $operator = $this->userWithRole('operator');
        $manager = $this->userWithRole('manager');

        $this->actingAs($operator)->get('/purchase/orders/create')->assertOk()->assertSee('Order header');

        $this->actingAs($operator)->post('/purchase/orders', $this->validPayload())
            ->assertRedirect();

        $po = PurchaseOrder::where('po_number', 'PO-000001')->firstOrFail();
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $po->status);
        $this->assertCount(2, $po->items);

        $this->actingAs($operator)->get('/purchase/orders?q=PO-000001')
            ->assertOk()
            ->assertSee('PO-000001')
            ->assertSee('Kovai Spinners');

        // Edit draft
        $this->actingAs($operator)->get("/purchase/orders/{$po->id}/edit")->assertOk();
        $this->actingAs($operator)->put("/purchase/orders/{$po->id}", $this->validPayload([
            'reference' => 'REQ-101',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 80,
            ]],
        ]))->assertRedirect("/purchase/orders/{$po->id}");

        $this->assertSame('REQ-101', $po->fresh()->reference);
        $this->assertCount(1, $po->fresh()->items);

        // Submit as operator
        $this->actingAs($operator)->post("/purchase/orders/{$po->id}/submit")
            ->assertRedirect("/purchase/orders/{$po->id}")
            ->assertSessionHas('success');
        $this->assertSame(PurchaseOrder::STATUS_SUBMITTED, $po->fresh()->status);

        // Operator cannot approve (403)
        $this->actingAs($operator)->post("/purchase/orders/{$po->id}/approve")->assertForbidden();

        // Operator cannot edit submitted PO
        $this->actingAs($operator)->get("/purchase/orders/{$po->id}/edit")
            ->assertRedirect("/purchase/orders/{$po->id}")
            ->assertSessionHas('error');

        // Manager approves -> short-closes
        $this->actingAs($manager)->post("/purchase/orders/{$po->id}/approve")
            ->assertRedirect("/purchase/orders/{$po->id}")
            ->assertSessionHas('success');
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po->fresh()->status);

        $this->actingAs($manager)->post("/purchase/orders/{$po->id}/close")
            ->assertRedirect("/purchase/orders/{$po->id}")
            ->assertSessionHas('success');
        $this->assertSame(PurchaseOrder::STATUS_CLOSED, $po->fresh()->status);
    }

    public function test_cancel_and_delete_guards_and_domain_exception_flash_handling(): void
    {
        $admin = $this->userWithRole('admin');
        $operator = $this->userWithRole('operator');

        // Packaging unit without ProductUnitSetting returns flash error (never 500)
        $this->actingAs($operator)
            ->from('/purchase/orders/create')
            ->post('/purchase/orders', $this->validPayload([
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->bale->id,
                    'ordered_quantity' => 5,
                ]],
            ]))
            ->assertRedirect('/purchase/orders/create')
            ->assertSessionHas('error');

        // Create and delete a draft PO
        $this->actingAs($admin)->post('/purchase/orders', $this->validPayload());
        $draftPo = PurchaseOrder::firstOrFail();

        $this->actingAs($operator)->delete("/purchase/orders/{$draftPo->id}")->assertForbidden();
        $this->actingAs($admin)->delete("/purchase/orders/{$draftPo->id}")
            ->assertRedirect('/purchase/orders')
            ->assertSessionHas('success');
        $this->assertSoftDeleted($draftPo);

        // Create second PO, approve it, attach a GRN -> cancel & delete refused cleanly
        $this->actingAs($admin)->post('/purchase/orders', $this->validPayload(['po_number' => 'PO-LOCKED']));
        $lockedPo = PurchaseOrder::where('po_number', 'PO-LOCKED')->firstOrFail();
        $this->actingAs($admin)->post("/purchase/orders/{$lockedPo->id}/approve");

        GoodsReceipt::create([
            'company_id' => $this->company->id,
            'grn_number' => 'GRN-BLOCK',
            'purchase_order_id' => $lockedPo->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
        ]);

        $this->actingAs($admin)->post("/purchase/orders/{$lockedPo->id}/cancel")
            ->assertRedirect("/purchase/orders/{$lockedPo->id}")
            ->assertSessionHas('error');
        $this->actingAs($admin)->delete("/purchase/orders/{$lockedPo->id}")
            ->assertRedirect("/purchase/orders/{$lockedPo->id}")
            ->assertSessionHas('error');
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $lockedPo->fresh()->status);
    }

    public function test_cross_company_isolation_and_form_validation(): void
    {
        $admin = $this->userWithRole('admin');
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $otherSupplier = Supplier::create(['company_id' => $otherCompany->id, 'code' => 'SUP-B', 'name' => 'Beta Sup']);
        $otherGodown = Godown::create(['company_id' => $otherCompany->id, 'code' => 'BGW', 'name' => 'Beta Store']);

        $foreignPo = PurchaseOrder::create([
            'company_id' => $otherCompany->id,
            'po_number' => 'PO-FOREIGN',
            'supplier_id' => $otherSupplier->id,
            'order_date' => '2026-12-06',
            'status' => PurchaseOrder::STATUS_DRAFT,
        ]);

        // Cross-company routes -> 403
        $this->actingAs($admin)->get("/purchase/orders/{$foreignPo->id}")->assertForbidden();
        $this->actingAs($admin)->get("/purchase/orders/{$foreignPo->id}/edit")->assertForbidden();
        $this->actingAs($admin)->put("/purchase/orders/{$foreignPo->id}", $this->validPayload())->assertForbidden();
        $this->actingAs($admin)->post("/purchase/orders/{$foreignPo->id}/submit")->assertForbidden();
        $this->actingAs($admin)->post("/purchase/orders/{$foreignPo->id}/approve")->assertForbidden();
        $this->actingAs($admin)->post("/purchase/orders/{$foreignPo->id}/close")->assertForbidden();
        $this->actingAs($admin)->post("/purchase/orders/{$foreignPo->id}/cancel")->assertForbidden();
        $this->actingAs($admin)->delete("/purchase/orders/{$foreignPo->id}")->assertForbidden();

        // Mismatched variant (fabricBlue on yarn) + foreign godown rejected
        $this->actingAs($admin)->post('/purchase/orders', $this->validPayload([
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'product_variant_id' => $this->fabricBlue->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 10,
                'target_godown_id' => $otherGodown->id,
            ]],
        ]))->assertSessionHasErrors(['items.0.product_variant_id', 'items.0.target_godown_id']);

        // Location without godown rejected
        $this->actingAs($admin)->post('/purchase/orders', $this->validPayload([
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 10,
                'target_location_id' => $this->rackA1->id,
            ]],
        ]))->assertSessionHasErrors('items.0.target_location_id');
    }

    public function test_product_default_destination_can_be_configured_via_product_ui(): void
    {
        $admin = $this->userWithRole('admin');
        $otherGodown = Godown::create(['company_id' => $this->company->id, 'code' => 'DYE', 'name' => 'Dyeing']);
        $dyeBin = Location::create(['company_id' => $this->company->id, 'godown_id' => $otherGodown->id, 'code' => 'D-01', 'name' => 'Dye Bin']);

        $this->actingAs($admin)->get("/masters/products/{$this->yarn->id}/edit")
            ->assertOk()
            ->assertSee('Default destination godown');

        // Mismatched location (dyeBin under main godown) rejected
        $this->actingAs($admin)->put("/masters/products/{$this->yarn->id}", [
            'product_type_id' => $this->yarn->product_type_id,
            'code' => $this->yarn->code,
            'name' => $this->yarn->name,
            'default_godown_id' => $this->main->id,
            'default_location_id' => $dyeBin->id,
        ])->assertSessionHasErrors('default_location_id');

        // Valid godown + location persisted
        $this->actingAs($admin)->put("/masters/products/{$this->yarn->id}", [
            'product_type_id' => $this->yarn->product_type_id,
            'code' => $this->yarn->code,
            'name' => $this->yarn->name,
            'default_godown_id' => $this->main->id,
            'default_location_id' => $this->rackA1->id,
            'is_active' => '1',
        ])->assertRedirect('/masters/products')->assertSessionHas('success');

        $this->assertSame($this->main->id, $this->yarn->fresh()->default_godown_id);
        $this->assertSame($this->rackA1->id, $this->yarn->fresh()->default_location_id);
    }
}
