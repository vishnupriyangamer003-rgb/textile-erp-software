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

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\PackageStockBridge;
use App\Support\Inventory\StockPostingService;
use App\Support\Purchase\GoodsReceiptService;
use App\Support\Purchase\PurchaseOrderService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Goods Receipt (GRN) HTTP CRUD, PO prefill, split allocations, quality hold,
 * destination override authorization, and package receipt UI (Milestone 5.4).
 */
class GoodsReceiptUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Supplier $supplier;

    private Product $yarn;

    private Product $fabric;

    private ProductVariant $fabricVariant;

    private Godown $main;

    private Godown $dye;

    private Location $rackA1;

    private Location $binB1;

    private Unit $kg;

    private Unit $m;

    private Unit $roll;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->supplier = Supplier::create(['company_id' => $this->company->id, 'code' => 'SUP-1', 'name' => 'Kovai Spinners']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'GEN', 'name' => 'General']);
        $this->yarn = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'COM40', 'name' => 'Combed 40s Yarn']);
        $this->fabric = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);
        $this->fabricVariant = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'sku' => 'POP1-WHT',
            'name' => 'Poplin White',
            'combination' => [],
            'combo_hash' => sha1('pop1-wht'),
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->dye = Godown::create(['company_id' => $this->company->id, 'code' => 'DYE', 'name' => 'Dyeing Store']);
        $this->rackA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-01', 'name' => 'Rack A1']);
        $this->binB1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->dye->id, 'code' => 'B-01', 'name' => 'Bin B1']);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();
        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();
    }

    private function userWithRole(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId ?? $this->company->id])->save();
        $user->assignRole($role);

        return $user;
    }

    private function approvedPo(float $qty = 100): PurchaseOrder
    {
        $manager = $this->userWithRole('manager');
        $po = app(PurchaseOrderService::class)->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => $qty,
                'target_godown_id' => $this->main->id,
                'target_location_id' => $this->rackA1->id,
            ]],
        ], $manager);

        return app(PurchaseOrderService::class)->approve($po, $manager);
    }

    public function test_grn_from_po_draft_then_post_with_quality_hold_and_partial_receipt(): void
    {
        $operator = $this->userWithRole('operator');
        $po = $this->approvedPo(100);
        $poItem = $po->items->first();

        // Create screen pre-fills PO line and suggested destination
        $this->actingAs($operator)
            ->get("/purchase/grns/create?purchase_order_id={$po->id}")
            ->assertOk()
            ->assertSee($po->po_number)
            ->assertSee('MAIN')
            ->assertSee('po_line_target');

        // Save as draft (60 received: 50 accepted into MAIN/A-01, 5 held, 5 rejected)
        $this->actingAs($operator)->post('/purchase/grns', [
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'supplier_challan_no' => 'CH-900',
            'post_now' => '0',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 60,
                'accepted_quantity' => 50,
                'held_quantity' => 5,
                'rejected_quantity' => 5,
                'hold_reason' => 'Moisture check',
                'rejection_reason' => 'Torn bag',
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA1->id,
                    'quantity' => 50,
                ]],
            ]],
        ])->assertRedirect();

        $grn = GoodsReceipt::where('grn_number', 'GRN-000001')->firstOrFail();
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $grn->status);
        $this->assertSame(0, StockBalance::count());

        // Show page displays draft with Post GRN action
        $this->actingAs($operator)->get("/purchase/grns/{$grn->id}")
            ->assertOk()
            ->assertSee('GRN-000001')
            ->assertSee('Post GRN');

        // Post draft GRN
        $this->actingAs($operator)->post("/purchase/grns/{$grn->id}/post")
            ->assertRedirect("/purchase/grns/{$grn->id}")
            ->assertSessionHas('success');

        $this->assertSame(GoodsReceipt::STATUS_POSTED, $grn->fresh()->status);
        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->fresh()->status);
        $this->assertSame(45.0, $poItem->fresh()->pendingQuantity());

        $stockPosting = app(StockPostingService::class);
        $this->assertSame(50.0, $stockPosting->onHand($this->company->id, $this->yarn->id));
        $this->assertSame(5.0, app(GoodsReceiptService::class)->heldStockTotal($this->company->id, $this->yarn->id));
        $stockPosting->assertInvariants();

        // Posted GRN cannot be deleted
        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)->delete("/purchase/grns/{$grn->id}")
            ->assertRedirect("/purchase/grns/{$grn->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($grn->fresh());
    }

    public function test_destination_override_returns_403_for_operator_and_succeeds_with_audit_for_manager(): void
    {
        $operator = $this->userWithRole('operator');
        $manager = $this->userWithRole('manager');
        $po = $this->approvedPo(50);
        $poItem = $po->items->first();

        // 1. Operator attempting save-and-post with destination override (MAIN/A-01 -> DYE/B-01) gets 403 before any DB write
        $this->actingAs($operator)->post('/purchase/grns', [
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 20,
                'allocations' => [[
                    'godown_id' => $this->dye->id,
                    'location_id' => $this->binB1->id,
                    'quantity' => 20,
                    'override_reason' => 'Urgent dyeing batch',
                ]],
            ]],
        ])->assertForbidden();

        $this->assertSame(0, GoodsReceipt::count());
        $this->assertSame(0, StockMovement::count());

        // 2. Operator saves as draft with override, then attempts POST /post -> 403 before mutating
        $this->actingAs($operator)->post('/purchase/grns', [
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '0',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 20,
                'allocations' => [[
                    'godown_id' => $this->dye->id,
                    'location_id' => $this->binB1->id,
                    'quantity' => 20,
                    'override_reason' => 'Urgent dyeing batch',
                ]],
            ]],
        ])->assertRedirect();

        $draft = GoodsReceipt::firstOrFail();

        $this->actingAs($operator)->post("/purchase/grns/{$draft->id}/post")->assertForbidden();
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $draft->fresh()->status);

        // 3. Manager posts the draft -> succeeds and writes destination_overridden audit row
        $this->actingAs($manager)->post("/purchase/grns/{$draft->id}/post")
            ->assertRedirect("/purchase/grns/{$draft->id}")
            ->assertSessionHas('success');

        $allocation = $draft->fresh('items.allocations')->items->first()->allocations->first();
        $this->assertTrue($allocation->is_override);
        $this->assertSame($manager->id, $allocation->overridden_by);

        $audit = AuditLog::forModel($allocation)->where('action', 'destination_overridden')->first();
        $this->assertNotNull($audit);
        $this->assertSame('Urgent dyeing batch', $audit->after['reason']);
        $this->assertSame(20.0, app(StockPostingService::class)->onHand($this->company->id, $this->yarn->id, null, $this->dye->id, $this->binB1->id));
    }

    public function test_standalone_grn_save_and_post_with_split_allocations_and_packages(): void
    {
        $manager = $this->userWithRole('manager');

        // Standalone fabric receipt: 100 M accepted, split 70 M (with 1 roll 45 M + 25 M loose) into MAIN/A-01 and 30 M into DYE/B-01
        $this->actingAs($manager)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'product_variant_id' => $this->fabricVariant->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 100,
                'accepted_quantity' => 100,
                'allocations' => [
                    [
                        'godown_id' => $this->main->id,
                        'location_id' => $this->rackA1->id,
                        'quantity' => 70,
                        'packages' => [[
                            'package_code' => 'ROLL-UI-1',
                            'package_type_id' => $this->roll->id,
                            'quantity_type' => InventoryPackage::QUANTITY_STANDARD,
                            'standard_quantity' => 45,
                            'quantity' => 45,
                        ]],
                    ],
                    [
                        'godown_id' => $this->dye->id,
                        'location_id' => $this->binB1->id,
                        'quantity' => 30,
                        'override_reason' => 'Direct to dyeing',
                    ],
                ],
            ]],
        ])->assertRedirect();

        $grn = GoodsReceipt::firstOrFail();
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $grn->status);

        $pkg = InventoryPackage::where('package_code', 'ROLL-UI-1')->firstOrFail();
        $this->assertSame($this->main->id, $pkg->godown_id);
        $this->assertSame($this->rackA1->id, $pkg->location_id);

        $stockPosting = app(StockPostingService::class);
        $this->assertSame(70.0, $stockPosting->onHand($this->company->id, $this->fabric->id, $this->fabricVariant->id, $this->main->id, $this->rackA1->id));
        $this->assertSame(30.0, $stockPosting->onHand($this->company->id, $this->fabric->id, $this->fabricVariant->id, $this->dye->id, $this->binB1->id));

        // Transfer package via PackageStockBridge works without double-posting
        app(PackageStockBridge::class)->address($pkg, $this->dye->id, $this->binB1->id, $manager->id, 'Shift roll');
        $this->assertSame(25.0, $stockPosting->onHand($this->company->id, $this->fabric->id, $this->fabricVariant->id, $this->main->id, $this->rackA1->id));
        $this->assertSame(75.0, $stockPosting->onHand($this->company->id, $this->fabric->id, $this->fabricVariant->id, $this->dye->id, $this->binB1->id));
        $stockPosting->assertInvariants();
    }

    public function test_cross_company_isolation_draft_delete_and_validation_errors(): void
    {
        $admin = $this->userWithRole('admin');
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $otherSupplier = Supplier::create(['company_id' => $otherCompany->id, 'code' => 'SUP-B', 'name' => 'Beta Sup']);
        $otherPo = PurchaseOrder::create([
            'company_id' => $otherCompany->id,
            'po_number' => 'PO-FOREIGN',
            'supplier_id' => $otherSupplier->id,
            'order_date' => '2026-12-06',
            'status' => PurchaseOrder::STATUS_APPROVED,
        ]);
        $foreignGrn = GoodsReceipt::create([
            'company_id' => $otherCompany->id,
            'grn_number' => 'GRN-FOREIGN',
            'supplier_id' => $otherSupplier->id,
            'receipt_date' => '2026-12-06',
            'status' => GoodsReceipt::STATUS_DRAFT,
        ]);

        // Cross-company -> 403
        $this->actingAs($admin)->get("/purchase/grns/create?purchase_order_id={$otherPo->id}")->assertForbidden();
        $this->actingAs($admin)->get("/purchase/grns/{$foreignGrn->id}")->assertForbidden();
        $this->actingAs($admin)->post("/purchase/grns/{$foreignGrn->id}/post")->assertForbidden();
        $this->actingAs($admin)->delete("/purchase/grns/{$foreignGrn->id}")->assertForbidden();

        // Mismatched location (binB1 belongs to dye, not main) rejected
        $this->actingAs($admin)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 10,
                'accepted_quantity' => 10,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'location_id' => $this->binB1->id,
                    'quantity' => 10,
                ]],
            ]],
        ])->assertSessionHasErrors('items.0.allocations.0.location_id');

        // Draft GRN deletes cleanly
        $this->actingAs($admin)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '0',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 10,
                'accepted_quantity' => 10,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 10,
                ]],
            ]],
        ])->assertRedirect();

        $draft = GoodsReceipt::where('company_id', $this->company->id)->firstOrFail();
        $this->actingAs($admin)->delete("/purchase/grns/{$draft->id}")
            ->assertRedirect('/purchase/grns')
            ->assertSessionHas('success');
        $this->assertNull($draft->fresh());
    }

    public function test_zero_accepted_grn_strips_empty_allocation_placeholders_but_rejects_non_empty_allocations(): void
    {
        $operator = $this->userWithRole('operator');

        // 1. Non-empty allocation when accepted_quantity == 0 is refused cleanly (flash error)
        $this->actingAs($operator)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 15,
                'accepted_quantity' => 0,
                'held_quantity' => 15,
                'hold_reason' => 'Moisture check',
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 15,
                ]],
            ]],
        ])->assertSessionHas('error');

        $this->assertSame(0, GoodsReceipt::count());

        // 2. Empty placeholder allocation row when accepted_quantity == 0 is normalized to [] and succeeds
        $this->actingAs($operator)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 15,
                'accepted_quantity' => 0,
                'held_quantity' => 10,
                'rejected_quantity' => 5,
                'hold_reason' => 'Moisture check',
                'rejection_reason' => 'Damaged cones',
                'allocations' => [[
                    'godown_id' => '',
                    'location_id' => '',
                    'department_id' => '',
                    'quantity' => '',
                    'override_reason' => '',
                ]],
            ]],
        ])->assertRedirect();

        $grn = GoodsReceipt::firstOrFail();
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $grn->status);
        $this->assertSame(0, StockBalance::count());
        $this->assertSame(10.0, app(GoodsReceiptService::class)->heldStockTotal($this->company->id, $this->yarn->id));
    }
}
