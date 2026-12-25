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

namespace Tests\Feature\Production;

use App\Models\Attachment;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductionOrder;
use App\Models\ProductionStage;
use App\Models\ProductType;
use App\Models\ProductUnitSetting;
use App\Models\SalesProductionRequirement;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Support\Bom\BomService;
use App\Support\Inventory\StockPostingService;
use App\Support\Production\ProductionOrderService;
use App\Support\Sales\SalesOrderService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Manufacturing UI, routes, permission gates, and end-to-end HTTP workflows (Phase 9.2).
 */
class ProductionUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Department $weaving;

    private Product $fabric;

    private Product $yarn;

    private Godown $main;

    private Location $rackA1;

    private Unit $m;

    private Unit $kg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'ALM']);
        $this->branch = Branch::create(['company_id' => $this->company->id, 'name' => 'Main Unit', 'code' => 'MU1']);
        $this->weaving = Department::create([
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'name' => 'Weaving',
            'code' => 'WEAV',
        ]);

        $fabType = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $yrnType = ProductType::create(['company_id' => $this->company->id, 'code' => 'YRN', 'name' => 'Yarn']);

        $this->fabric = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $fabType->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
            'is_active' => true,
        ]);

        $this->yarn = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $yrnType->id,
            'code' => 'COM40',
            'name' => '40s Combed Yarn',
            'is_active' => true,
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->rackA1 = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->main->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->kg = Unit::where('code', 'KG')->firstOrFail();

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'production_unit_id' => $this->m->id,
        ]);

        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'stock_unit_id' => $this->kg->id,
            'production_unit_id' => $this->kg->id,
        ]);

        $admin = $this->userWithRole('admin');

        app(StockPostingService::class)->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
            'reference' => 'OPENING-YRN',
            'user_id' => $admin->id,
        ]);

        $bom = app(BomService::class)->createBom([
            'company_id' => $this->company->id,
            'code' => 'BOM-POP1',
            'name' => 'Poplin Greige BOM',
            'product_id' => $this->fabric->id,
            'base_quantity' => 100,
            'yield_unit_id' => $this->m->id,
            'items' => [[
                'component_product_id' => $this->yarn->id,
                'quantity_mode' => 'fixed',
                'fixed_quantity' => 10,
                'unit_id' => $this->kg->id,
                'wastage_pct' => 0,
            ]],
        ], $admin);

        app(BomService::class)->approve($bom->versions()->firstOrFail(), $admin, now()->startOfDay()->toDateString());
    }

    private function userWithRole(string $role, ?Company $company = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => ($company ?? $this->company)->id])->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_guest_and_viewer_gates_and_live_sidebar_link(): void
    {
        $this->get('/production/orders')->assertRedirect('/login');

        $viewer = $this->userWithRole('viewer');
        $response = $this->actingAs($viewer)->get('/production/orders');
        $response->assertOk();
        $response->assertSee('Manufacturing orders');
        $response->assertSee('/production/orders');

        $this->actingAs($viewer)->get('/production/orders/create')->assertForbidden();
        $this->actingAs($viewer)->post('/production/stages', ['code' => 'S1', 'name' => 'Stage 1', 'sort_order' => 10])->assertForbidden();
    }

    public function test_full_order_based_lifecycle_with_excess_output_and_identities_over_http(): void
    {
        $operator = $this->userWithRole('operator');
        $customer = Customer::create(['company_id' => $this->company->id, 'code' => 'CUS-1', 'name' => 'Anand Knits']);

        $so = app(SalesOrderService::class)->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'order_date' => '2026-12-08',
            'items' => [[
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'ordered_quantity' => 10,
            ]],
        ], $operator);
        $so = app(SalesOrderService::class)->confirm($so, $operator);
        $soItem = $so->items()->firstOrFail();

        $this->actingAs($operator)->post('/production/stages', [
            'code' => 'WEAV',
            'name' => 'Weaving',
            'department_id' => $this->weaving->id,
            'sort_order' => 10,
        ])->assertRedirect('/production/stages');

        $this->actingAs($operator)->get('/production/orders/create')->assertOk();

        $createResponse = $this->actingAs($operator)->post('/production/orders', [
            'product_id' => $this->fabric->id,
            'department_id' => $this->weaving->id,
            'method' => ProductionOrder::METHOD_ORDER_BASED,
            'planned_quantity' => 50,
            'stock_unit_id' => $this->m->id,
            'links' => [[
                'sales_order_id' => $so->id,
                'sales_order_item_id' => $soItem->id,
                'linked_quantity' => 10,
            ]],
        ]);

        $order = ProductionOrder::query()->where('company_id', $this->company->id)->firstOrFail();
        $createResponse->assertRedirect("/production/orders/{$order->id}");

        $this->assertCount(1, $order->stages);
        $this->assertCount(1, $order->materialRequirements);
        $requirement = $order->materialRequirements()->firstOrFail();
        $this->assertEqualsWithDelta(5.0, (float) $requirement->required_stock_quantity, 0.000001);

        // Start order
        $this->actingAs($operator)
            ->post("/production/orders/{$order->id}/start")
            ->assertRedirect("/production/orders/{$order->id}");

        // Issue 6 kg yarn, return 1 kg, consume 4.5 kg + 0.5 kg wastage => 6 - 1 - 0.5 == 4.5
        $this->actingAs($operator)->post("/production/orders/{$order->id}/issues", [
            'material_requirement_id' => $requirement->id,
            'quantity' => 6,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ])->assertRedirect("/production/orders/{$order->id}");

        $this->actingAs($operator)->post("/production/orders/{$order->id}/returns", [
            'material_requirement_id' => $requirement->id,
            'quantity' => 1,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ])->assertRedirect("/production/orders/{$order->id}");

        $this->actingAs($operator)->post("/production/orders/{$order->id}/consumptions", [
            'material_requirement_id' => $requirement->id,
            'consumed_quantity' => 4.5,
            'wastage_quantity' => 0.5,
        ])->assertRedirect("/production/orders/{$order->id}");

        // Complete stage
        $orderStage = $order->stages()->firstOrFail();
        $this->actingAs($operator)
            ->post("/production/orders/{$order->id}/stages/{$orderStage->id}/complete")
            ->assertRedirect("/production/orders/{$order->id}");

        // Record 15 m good output (10 allocated to SO + 5 balance stock)
        $this->actingAs($operator)->post("/production/orders/{$order->id}/outputs", [
            'good_quantity' => 15,
            'rejected_quantity' => 1,
            'rework_quantity' => 0,
            'scrap_quantity' => 0,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ])->assertRedirect("/production/orders/{$order->id}");

        // Complete order
        $this->actingAs($operator)
            ->post("/production/orders/{$order->id}/complete")
            ->assertRedirect("/production/orders/{$order->id}");

        $order->refresh();
        $this->assertSame(ProductionOrder::STATUS_COMPLETED, $order->status);
        $this->assertEqualsWithDelta(10.0, $order->allocatedQuantity(), 0.000001);

        $show = $this->actingAs($operator)->get("/production/orders/{$order->id}");
        $show->assertOk();
        $show->assertSee($order->order_number);
        $show->assertSee('Completed');

        app(StockPostingService::class)->assertInvariants();
        $this->assertEqualsWithDelta(15.0, (float) StockBalance::query()
            ->where('company_id', $this->company->id)
            ->where('product_id', $this->fabric->id)
            ->value('quantity'), 0.000001);
    }

    public function test_draft_delete_reverts_requirement_and_stage_edits_preserve_snapshots(): void
    {
        $admin = $this->userWithRole('admin');

        $stage = ProductionStage::create([
            'company_id' => $this->company->id,
            'code' => 'FIN',
            'name' => 'Finishing',
            'sort_order' => 20,
            'is_active' => true,
        ]);

        $customer = Customer::create(['company_id' => $this->company->id, 'code' => 'CUS-2', 'name' => 'Bala Knits']);
        $so = app(SalesOrderService::class)->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'order_date' => '2026-12-08',
            'items' => [[
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'ordered_quantity' => 25,
            ]],
        ], $admin);
        $so = app(SalesOrderService::class)->confirm($so, $admin);
        $soItem = $so->items()->firstOrFail();

        $requirement = SalesProductionRequirement::create([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'sales_order_item_id' => $soItem->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'required_stock_quantity' => 25,
            'available_stock_snapshot' => 0,
            'allocated_stock_snapshot' => 0,
            'shortfall_quantity' => 25,
            'status' => SalesProductionRequirement::STATUS_PENDING,
            'requested_at' => now(),
        ]);

        $order = app(ProductionOrderService::class)->create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'planned_quantity' => 25,
            'sales_production_requirement_id' => $requirement->id,
        ], $admin);

        // Editing or deleting configured stage never mutates the snapshot on $order
        $this->actingAs($admin)->put("/production/stages/{$stage->id}", [
            'code' => 'FIN2',
            'name' => 'Final Pack',
            'sort_order' => 30,
        ])->assertRedirect('/production/stages');
        $this->assertSame('Finishing', $order->stages()->firstOrFail()->name);

        $this->actingAs($admin)
            ->delete("/production/stages/{$stage->id}")
            ->assertRedirect('/production/stages');
        $this->assertSame(1, $order->stages()->count());

        // Deleting draft order reverts bound requirement back to pending
        $this->actingAs($admin)
            ->delete("/production/orders/{$order->id}")
            ->assertRedirect('/production/orders');

        $this->assertNull(ProductionOrder::find($order->id));
        $requirement->refresh();
        $this->assertSame(SalesProductionRequirement::STATUS_PENDING, $requirement->status);
        $this->assertNull($requirement->production_order_id);
    }

    public function test_job_card_attachments_and_cross_company_isolation(): void
    {
        Storage::fake('local');

        $admin = $this->userWithRole('admin');
        $order = app(ProductionOrderService::class)->create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'method' => ProductionOrder::METHOD_STOCK_BASED,
            'planned_quantity' => 20,
        ], $admin);

        $file = UploadedFile::fake()->create('job-card.pdf', 32, 'application/pdf');
        $this->actingAs($admin)->post('/production/attachments', [
            'attachable_type' => 'production_order',
            'attachable_id' => $order->id,
            'category' => Attachment::CATEGORY_SPEC_SHEET,
            'caption' => 'Weave spec',
            'file' => $file,
        ])->assertSessionHas('success');

        $attachment = $order->attachments()->firstOrFail();
        $this->actingAs($admin)->get("/production/attachments/{$attachment->id}/download")->assertOk();

        // Cross-company user cannot read, mutate, or detach
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $foreignAdmin = $this->userWithRole('admin', $otherCompany);

        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreignAdmin)->get("/production/orders/{$order->id}")->assertForbidden();
        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreignAdmin)->post("/production/orders/{$order->id}/start")->assertForbidden();
        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreignAdmin)->get("/production/attachments/{$attachment->id}/download")->assertForbidden();
        $this->withSession(['current_company_id' => $otherCompany->id])
            ->actingAs($foreignAdmin)->delete("/production/attachments/{$attachment->id}")->assertForbidden();

        // Owner detaches cleanly
        $this->withSession(['current_company_id' => $this->company->id])
            ->actingAs($admin)->delete("/production/attachments/{$attachment->id}")->assertSessionHas('success');
        $this->assertNull(Attachment::find($attachment->id));
    }
}
