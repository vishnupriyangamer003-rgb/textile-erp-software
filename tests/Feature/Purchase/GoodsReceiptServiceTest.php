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
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\PackageStockBridge;
use App\Support\Inventory\StockPostingService;
use App\Support\Purchase\GoodsReceiptService;
use App\Support\Purchase\PurchaseException;
use App\Support\Purchase\PurchaseOrderService;
use App\Support\Units\PackageService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GoodsReceiptService invariants (Milestone 5.3, SPEC §3 #1–#8).
 */
class GoodsReceiptServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Supplier $supplier;

    private Product $yarn;

    private Product $fabric;

    private Godown $main;

    private Godown $dye;

    private Location $rackA1;

    private Location $binB1;

    private Unit $kg;

    private Unit $g;

    private Unit $m;

    private Unit $bale;

    private Unit $roll;

    private User $operator;

    private User $manager;

    private PurchaseOrderService $poService;

    private GoodsReceiptService $grnService;

    private StockPostingService $stockPosting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->supplier = Supplier::create([
            'company_id' => $this->company->id,
            'code' => 'SUP-01',
            'name' => 'Kovai Spinners',
        ]);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'GEN', 'name' => 'General']);
        $this->yarn = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'COM40', 'name' => 'Combed 40s Yarn']);
        $this->fabric = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->dye = Godown::create(['company_id' => $this->company->id, 'code' => 'DYE', 'name' => 'Dyeing Store']);
        $this->rackA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-01', 'name' => 'Rack A1']);
        $this->binB1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->dye->id, 'code' => 'B-01', 'name' => 'Bin B1']);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();
        $this->g = Unit::where('code', 'G')->firstOrFail();
        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->bale = Unit::where('code', 'BALE')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();

        $this->operator = User::factory()->create();
        $this->operator->forceFill(['company_id' => $this->company->id])->save();
        $this->operator->assignRole('operator');

        $this->manager = User::factory()->create();
        $this->manager->forceFill(['company_id' => $this->company->id])->save();
        $this->manager->assignRole('manager');

        $this->poService = app(PurchaseOrderService::class);
        $this->grnService = app(GoodsReceiptService::class);
        $this->stockPosting = app(StockPostingService::class);
    }

    public function test_allocation_sum_must_equal_accepted_quantity_and_zero_accepted_requires_empty_allocations(): void
    {
        // Over-allocation rejected
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-06',
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 50,
                    'accepted_quantity' => 50,
                    'allocations' => [
                        ['godown_id' => $this->main->id, 'quantity' => 30],
                        ['godown_id' => $this->main->id, 'location_id' => $this->rackA1->id, 'quantity' => 25],
                    ],
                ]],
            ], $this->operator);
            $this->fail('Over-allocation must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Under-allocation rejected
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-06',
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 50,
                    'accepted_quantity' => 50,
                    'allocations' => [
                        ['godown_id' => $this->main->id, 'quantity' => 45],
                    ],
                ]],
            ], $this->operator);
            $this->fail('Under-allocation must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Accepted == 0 with non-empty allocations rejected
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-06',
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 20,
                    'accepted_quantity' => 0,
                    'held_quantity' => 20,
                    'allocations' => [
                        ['godown_id' => $this->main->id, 'quantity' => 20],
                    ],
                ]],
            ], $this->operator);
            $this->fail('Non-empty allocations when accepted == 0 must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Accepted == 0 with empty allocations succeeds and posts zero stock movements
        $holdOnlyGrn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 0,
                'held_quantity' => 20,
                'hold_reason' => 'Moisture check pending',
                'allocations' => [],
            ]],
        ], $this->operator);

        $posted = $this->grnService->post($holdOnlyGrn, $this->operator);
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $posted->status);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());
        $this->assertSame(20.0, $this->grnService->heldStockTotal($this->company->id, $this->yarn->id));
    }

    public function test_split_conversion_rounding_reconciliation_eliminates_ulp_drift(): void
    {
        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'purchase_unit_id' => $this->g->id,
            'stock_unit_id' => $this->kg->id,
        ]);

        // 1 G = 0.001 KG; also create a product override with a repeating factor (1 PACK/G -> KG with 0.3333333)
        // Here 1000.0005 G -> 1.000001 KG when rounded, split across 3 allocations in G: 333.333500 each
        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'from_unit_id' => $this->g->id,
            'to_unit_id' => $this->kg->id,
            'factor' => 0.001001,
            'is_active' => true,
        ]);

        // accepted = 10.000000 G -> accepted_stock_quantity = round(10 * 0.001001, 6) = 0.010010 KG
        // Split 3 ways in G: 3.333333 + 3.333333 + 3.333334 = 10.000000 G
        // Individual conversions: 0.003337 + 0.003337 + 0.003337 = 0.010011 (!= 0.010010) without reconciliation!
        $grn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->g->id,
                'received_quantity' => 10,
                'accepted_quantity' => 10,
                'allocations' => [
                    ['godown_id' => $this->main->id, 'quantity' => 3.333333],
                    ['godown_id' => $this->main->id, 'location_id' => $this->rackA1->id, 'quantity' => 3.333333],
                    ['godown_id' => $this->dye->id, 'quantity' => 3.333334, 'override_reason' => 'Dyeing floor trial'],
                ],
            ]],
        ], $this->manager);

        $posted = $this->grnService->post($grn, $this->manager);
        $item = $posted->items->first();
        $allocs = $item->allocations;

        $this->assertSame(0.01001, $item->accepted_stock_quantity);
        $this->assertSame(
            $item->accepted_stock_quantity,
            round((float) $allocs->sum('stock_quantity'), 6),
            'Split allocations must reconcile exactly to accepted_stock_quantity.',
        );
        $this->assertSame(0.01001, $this->stockPosting->onHand($this->company->id, $this->yarn->id));
        $this->stockPosting->assertInvariants();
    }

    public function test_partial_receipt_held_pending_math_cross_unit_conversion_and_quality_hold_isolation(): void
    {
        ProductUnitSetting::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'purchase_unit_id' => $this->bale->id,
            'stock_unit_id' => $this->kg->id,
        ]);

        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'from_unit_id' => $this->bale->id,
            'to_unit_id' => $this->kg->id,
            'factor' => 25,
            'is_active' => true,
        ]);

        ProductUnitConversion::create([
            'company_id' => $this->company->id,
            'product_id' => $this->yarn->id,
            'from_unit_id' => $this->kg->id,
            'to_unit_id' => $this->bale->id,
            'factor' => 0.04,
            'is_active' => true,
        ]);

        // PO for 4 BALE (= 100 KG)
        $po = $this->poService->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->bale->id,
                'ordered_quantity' => 4,
            ]],
        ], $this->operator);

        $po = $this->poService->approve($po, $this->manager);
        $poItem = $po->items->first();

        // Attempting to change PO-linked line classification (e.g. raw_material -> stage_material) must be refused
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
                'purchase_order_id' => $po->id,
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-06',
                'items' => [[
                    'purchase_order_item_id' => $poItem->id,
                    'item_classification' => PurchaseOrderItem::CLASS_STAGE_MATERIAL,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 25,
                    'accepted_quantity' => 25,
                    'allocations' => [
                        ['godown_id' => $this->dye->id, 'quantity' => 25],
                    ],
                ]],
            ], $this->operator);
            $this->fail('Altering item_classification on a PO-linked GRN line must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // GRN 1 received in KG: 50 accepted (2 BALE), 25 held (1 BALE), 25 rejected (1 BALE)
        $grn1 = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 100,
                'accepted_quantity' => 50,
                'held_quantity' => 25,
                'rejected_quantity' => 25,
                'hold_reason' => 'Count variance QA check',
                'rejection_reason' => 'Wet bale',
                'allocations' => [
                    ['godown_id' => $this->main->id, 'location_id' => $this->rackA1->id, 'quantity' => 50],
                ],
            ]],
        ], $this->operator);

        $this->grnService->post($grn1, $this->operator);

        $poItem->refresh();
        $po->refresh();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->status);
        $this->assertSame(4.0, $poItem->received_quantity);
        $this->assertSame(2.0, $poItem->accepted_quantity);
        $this->assertSame(1.0, $poItem->held_quantity);
        $this->assertSame(1.0, $poItem->rejected_quantity);
        // Pending: 4 - 2 (accepted) - 1 (held) = 1 BALE (25 KG) — rejected 1 BALE stays re-receivable
        $this->assertSame(1.0, $poItem->pendingQuantity());

        // On-hand stock MUST only be the 50 KG accepted (25 KG held & 25 KG rejected excluded)
        $this->assertSame(50.0, $this->stockPosting->onHand($this->company->id, $this->yarn->id));
        $this->assertSame(25.0, $this->grnService->heldStockTotal($this->company->id, $this->yarn->id));

        // Quality-held quantity cannot be issued via StockPostingService
        try {
            $this->stockPosting->issue([
                'company_id' => $this->company->id,
                'product_id' => $this->yarn->id,
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA1->id,
                'quantity' => 51,
            ]);
            $this->fail('Issuing into held quantity must be refused.');
        } catch (InventoryException) {
            $this->assertTrue(true);
        }

        // GRN 2 attempting 26 KG (> 25 KG = 1 BALE pending) is refused
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
                'purchase_order_id' => $po->id,
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-07',
                'items' => [[
                    'purchase_order_item_id' => $poItem->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 26,
                    'accepted_quantity' => 26,
                    'allocations' => [
                        ['godown_id' => $this->main->id, 'quantity' => 26],
                    ],
                ]],
            ], $this->operator);
            $this->fail('Over-receipt beyond pendingQuantity must be refused.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // GRN 2 receiving remaining 1 BALE (25 KG) accepted succeeds; PO remains partially_received because 1 BALE is still held
        $grn2 = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-07',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 25,
                'accepted_quantity' => 25,
                'allocations' => [
                    ['godown_id' => $this->main->id, 'quantity' => 25],
                ],
            ]],
        ], $this->operator);

        $this->grnService->post($grn2, $this->operator);
        $this->assertSame(0.0, $poItem->fresh()->pendingQuantity());
        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->fresh()->status);
        $this->assertSame(75.0, $this->stockPosting->onHand($this->company->id, $this->yarn->id));

        // Full receipt auto-transitions PO to received when accepted >= ordered
        $poFull = $this->poService->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'ordered_quantity' => 60,
            ]],
        ], $this->operator);
        $poFull = $this->poService->approve($poFull, $this->manager);

        $grnFull = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $poFull->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-07',
            'items' => [[
                'purchase_order_item_id' => $poFull->items->first()->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 60,
                'accepted_quantity' => 60,
                'allocations' => [
                    ['godown_id' => $this->main->id, 'quantity' => 60],
                ],
            ]],
        ], $this->operator);

        $this->grnService->post($grnFull, $this->operator);
        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $poFull->fresh()->status);
        $this->assertSame(PurchaseOrderItem::STATUS_RECEIVED, $poFull->items->first()->fresh()->status);
    }

    public function test_destination_override_requires_purchase_approve_and_reason_and_writes_audit_log(): void
    {
        // Operator tries to override MAIN -> DYE
        $grnForOperator = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 20,
                'allocations' => [
                    ['godown_id' => $this->dye->id, 'quantity' => 20, 'override_reason' => 'Urgent dyeing'],
                ],
            ]],
        ], $this->operator);

        try {
            $this->grnService->post($grnForOperator, $this->operator);
            $this->fail('Operator without purchase.approve cannot post a destination override.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Manager without override_reason is also blocked
        $grnNoReason = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 20,
                'allocations' => [
                    ['godown_id' => $this->dye->id, 'quantity' => 20],
                ],
            ]],
        ], $this->manager);

        try {
            $this->grnService->post($grnNoReason, $this->manager);
            $this->fail('Override without reason must be refused.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Manager WITH purchase.approve + non-empty reason succeeds and writes AuditLog('destination_overridden')
        $this->actingAs($this->manager);
        $posted = $this->grnService->post($grnForOperator, $this->manager);
        $allocation = $posted->items->first()->allocations->first();

        $this->assertTrue($allocation->is_override);
        $this->assertSame($this->manager->id, $allocation->overridden_by);
        $this->assertNotNull($allocation->overridden_at);

        $overrideAudit = AuditLog::forModel($allocation)
            ->where('action', 'destination_overridden')
            ->first();

        $this->assertNotNull($overrideAudit);
        $this->assertSame($this->main->id, $overrideAudit->before['godown_id']);
        $this->assertSame($this->dye->id, $overrideAudit->after['godown_id']);
        $this->assertSame('Urgent dyeing', $overrideAudit->after['reason']);

        // Refinement: suggested MAIN/null -> allocating MAIN/A-01 by operator is NOT an override
        $grnRefine = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 15,
                'accepted_quantity' => 15,
                'allocations' => [
                    ['godown_id' => $this->main->id, 'location_id' => $this->rackA1->id, 'quantity' => 15],
                ],
            ]],
        ], $this->operator);

        $refinedPosted = $this->grnService->post($grnRefine, $this->operator);
        $refinedAlloc = $refinedPosted->items->first()->allocations->first();
        $this->assertFalse($refinedAlloc->is_override);
        $this->assertNull(AuditLog::forModel($refinedAlloc)->where('action', 'destination_overridden')->first());
    }

    public function test_grn_packages_set_godown_from_birth_and_subsequent_bridge_transfer_does_not_double_post(): void
    {
        $grn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 100,
                'accepted_quantity' => 100,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA1->id,
                    'quantity' => 100,
                    'packages' => [
                        [
                            'package_code' => 'R-GRN-1',
                            'package_type_id' => $this->roll->id,
                            'quantity_type' => InventoryPackage::QUANTITY_STANDARD,
                            'standard_quantity' => 45,
                            'quantity' => 45,
                        ],
                        [
                            'package_code' => 'R-GRN-2',
                            'package_type_id' => $this->roll->id,
                            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
                            'quantity' => 40.5,
                        ],
                    ],
                ]],
            ]],
        ], $this->operator);

        $posted = $this->grnService->post($grn, $this->operator);
        $alloc = $posted->items->first()->allocations->first();
        $pkgs = $alloc->packages;

        // 45 + 40.5 packaged + 14.5 loose remainder = 100
        $this->assertCount(2, $pkgs);
        $this->assertNotNull($alloc->stock_movement_id, 'Loose remainder (14.5 m) must have its own StockMovement');
        $this->assertSame(100.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));
        $this->assertSame(3, StockMovement::where('movement_type', StockMovement::TYPE_INWARD)->count());

        $pkg1 = InventoryPackage::where('package_code', 'R-GRN-1')->firstOrFail();
        $this->assertSame($this->main->id, $pkg1->godown_id);
        $this->assertSame($this->rackA1->id, $pkg1->location_id);
        $this->assertSame(PackageMovement::TYPE_RECEIPT, $pkg1->movements()->first()->movement_type);
        $this->assertTrue(app(PackageService::class)->reconciles($pkg1));

        // Transfer R-GRN-1 via PackageStockBridge: must post a 2-leg TRANSFER, never another inward!
        app(PackageStockBridge::class)->address($pkg1, $this->dye->id, $this->binB1->id, $this->operator->id, 'Move to dyeing');

        $this->assertSame(55.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id, null, $this->main->id, $this->rackA1->id));
        $this->assertSame(45.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id, null, $this->dye->id, $this->binB1->id));
        $this->assertSame(100.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));
        $this->assertSame(2, StockMovement::where('movement_type', StockMovement::TYPE_TRANSFER)->count());
        $this->stockPosting->assertInvariants();

        // Auto-generated package code skips pre-existing PKG-XXXXXX codes without colliding
        $nextId = (int) InventoryPackage::query()->max('id') + 1;
        $collidingCode = 'PKG-'.str_pad((string) $nextId, 6, '0', STR_PAD_LEFT);
        app(PackageService::class)->create([
            'company_id' => $this->company->id,
            'package_code' => $collidingCode,
            'package_type_id' => $this->roll->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'original_quantity' => 10,
            'godown_id' => $this->main->id,
        ], $this->operator->id);

        $autoGrn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 20,
                'accepted_quantity' => 20,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA1->id,
                    'quantity' => 20,
                    'packages' => [[
                        'package_type_id' => $this->roll->id,
                        'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
                        'quantity' => 20,
                    ]],
                ]],
            ]],
        ], $this->operator);

        $postedAuto = $this->grnService->post($autoGrn, $this->operator);
        $generatedCode = $postedAuto->items->first()->allocations->first()->packages->first()->package_code;
        $this->assertNotSame($collidingCode, $generatedCode);
        $this->assertStringStartsWith('PKG-', $generatedCode);
    }

    public function test_double_post_is_refused_and_failed_post_rolls_back_atomically(): void
    {
        $po = $this->poService->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [
                [
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'ordered_quantity' => 50,
                ],
                [
                    'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                    'product_id' => $this->fabric->id,
                    'unit_id' => $this->m->id,
                    'ordered_quantity' => 50,
                ],
            ],
        ], $this->operator);
        $po = $this->poService->approve($po, $this->manager);

        // GRN with valid line 1, but line 2 attempts an unauthorized override (operator lacks purchase.approve)
        $failingGrn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [
                [
                    'purchase_order_item_id' => $po->items[0]->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 30,
                    'accepted_quantity' => 30,
                    'allocations' => [['godown_id' => $this->main->id, 'quantity' => 30]],
                ],
                [
                    'purchase_order_item_id' => $po->items[1]->id,
                    'unit_id' => $this->m->id,
                    'received_quantity' => 20,
                    'accepted_quantity' => 20,
                    'allocations' => [['godown_id' => $this->dye->id, 'quantity' => 20, 'override_reason' => 'Blocked for operator']],
                ],
            ],
        ], $this->operator);

        try {
            $this->grnService->post($failingGrn, $this->operator);
            $this->fail('Line 2 failure must abort posting.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Everything from line 1 must be rolled back completely
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $failingGrn->fresh()->status);
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po->fresh()->status);
        $this->assertSame(0.0, $po->items[0]->fresh()->accepted_quantity);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());

        // Now post as manager -> succeeds once, then double-post fails cleanly
        $posted = $this->grnService->post($failingGrn, $this->manager);
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $posted->status);
        $this->assertSame(30.0, $this->stockPosting->onHand($this->company->id, $this->yarn->id));
        $this->assertSame(20.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));

        $this->expectException(PurchaseException::class);
        $this->grnService->post($posted, $this->manager);
    }
}
