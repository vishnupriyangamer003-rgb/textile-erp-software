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

use App\Models\Company;
use App\Models\Godown;
use App\Models\GoodsReceipt;
use App\Models\InventoryPackage;
use App\Models\Location;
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
 * Gate 2 adversarial boundary, authorization, rounding, package-collision,
 * and PO/GRN lifecycle edge-case regression tests (Phase 5).
 */
class PurchaseEdgeCasesTest extends TestCase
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

    private Unit $m;

    private Unit $bale;

    private Unit $roll;

    private User $operator;

    private User $manager;

    private User $admin;

    private PurchaseOrderService $poService;

    private GoodsReceiptService $grnService;

    private StockPostingService $stockPosting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'ALP']);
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
        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->bale = Unit::where('code', 'BALE')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();

        $this->operator = $this->makeUser('operator');
        $this->manager = $this->makeUser('manager');
        $this->admin = $this->makeUser('admin');

        $this->poService = app(PurchaseOrderService::class);
        $this->grnService = app(GoodsReceiptService::class);
        $this->stockPosting = app(StockPostingService::class);
    }

    private function makeUser(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId ?? $this->company->id])->save();
        $user->assignRole($role);

        return $user;
    }

    public function test_tampered_suggestion_and_override_fields_in_request_cannot_bypass_purchase_approve(): void
    {
        // Standalone raw_material suggests MAIN; operator attempts to spoof suggested_godown_id=DYE & is_override=0
        $this->actingAs($this->operator)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 10,
                'accepted_quantity' => 10,
                'suggested_godown_id' => $this->dye->id,
                'suggested_location_id' => $this->binB1->id,
                'allocations' => [[
                    'godown_id' => $this->dye->id,
                    'location_id' => $this->binB1->id,
                    'quantity' => 10,
                    'is_override' => '0',
                    'suggested_godown_id' => $this->dye->id,
                    'override_reason' => 'Spoof attempt',
                ]],
            ]],
        ])->assertForbidden();

        $this->assertSame(0, GoodsReceipt::count());
        $this->assertSame(0, StockMovement::count());

        // Saving draft with spoofed flags still computes is_override=true server-side and blocks operator post
        $this->actingAs($this->operator)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '0',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 10,
                'accepted_quantity' => 10,
                'suggested_godown_id' => $this->dye->id,
                'allocations' => [[
                    'godown_id' => $this->dye->id,
                    'location_id' => $this->binB1->id,
                    'quantity' => 10,
                    'is_override' => '0',
                    'override_reason' => 'Spoof attempt',
                ]],
            ]],
        ])->assertRedirect();

        $draft = GoodsReceipt::firstOrFail();
        $this->assertTrue($draft->items->first()->allocations->first()->is_override);
        $this->actingAs($this->operator)->post("/purchase/grns/{$draft->id}/post", ['is_override' => '0'])->assertForbidden();
        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $draft->fresh()->status);
    }

    public function test_po_linked_grn_cannot_alter_item_classification_to_bypass_destination_override_permission(): void
    {
        // PO line is raw_material without target_godown_id -> Tier 3 suggests MAIN
        $po = $this->poService->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 25,
            ]],
        ], $this->operator);
        $po = $this->poService->approve($po, $this->manager);
        $poItem = $po->items->first();

        // Operator (no purchase.approve) tries to send item_classification=stage_material so Tier 3 suggests DYE
        $response = $this->actingAs($this->operator)->post('/purchase/grns', [
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'item_classification' => PurchaseOrderItem::CLASS_STAGE_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 20,
                'allocations' => [[
                    'godown_id' => $this->dye->id,
                    'quantity' => 20,
                ]],
            ]],
        ]);

        // Must NOT post stock into DYE without purchase.approve!
        $this->assertSame(0.0, $this->stockPosting->onHand($this->company->id, $this->yarn->id, null, $this->dye->id));
        $this->assertTrue(
            in_array($response->getStatusCode(), [302, 403, 422], true),
            'Unexpected HTTP status when altering PO line classification.',
        );
        $this->assertSame(0, GoodsReceipt::where('status', GoodsReceipt::STATUS_POSTED)->count());
    }

    public function test_zero_accepted_grn_form_payload_with_hidden_empty_allocation_can_be_submitted(): void
    {
        // Mirrors the browser form payload from resources/views/purchase/grns/_form.blade.php
        // where row.allocations[0] remains in the DOM with empty strings when accepted_quantity == 0.
        $this->actingAs($this->operator)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 20,
                'accepted_quantity' => 0,
                'held_quantity' => 20,
                'rejected_quantity' => 0,
                'hold_reason' => 'Moisture test pending',
                'allocations' => [[
                    'godown_id' => '',
                    'location_id' => '',
                    'department_id' => '',
                    'quantity' => '',
                    'override_reason' => '',
                ]],
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

        $grn = GoodsReceipt::firstOrFail();
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $grn->status);
        $this->assertCount(0, $grn->items->first()->allocations);
        $this->assertSame(20.0, $this->grnService->heldStockTotal($this->company->id, $this->yarn->id));
        $this->assertSame(0, StockBalance::count());
    }

    public function test_draft_grn_rejects_mismatched_location_and_foreign_company_references(): void
    {
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $otherSupplier = Supplier::create(['company_id' => $otherCompany->id, 'code' => 'SUP-B', 'name' => 'Beta Sup']);
        $otherType = ProductType::create(['company_id' => $otherCompany->id, 'code' => 'OT', 'name' => 'Other']);
        $otherProduct = Product::create(['company_id' => $otherCompany->id, 'product_type_id' => $otherType->id, 'code' => 'OTH1', 'name' => 'Other Yarn']);
        $otherGodown = Godown::create(['company_id' => $otherCompany->id, 'code' => 'BGW', 'name' => 'Beta Store']);
        $otherPo = PurchaseOrder::create([
            'company_id' => $otherCompany->id,
            'po_number' => 'PO-B-1',
            'supplier_id' => $otherSupplier->id,
            'order_date' => '2026-12-06',
            'status' => PurchaseOrder::STATUS_APPROVED,
        ]);
        $otherPoItem = PurchaseOrderItem::create([
            'company_id' => $otherCompany->id,
            'purchase_order_id' => $otherPo->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $otherProduct->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 10,
            'stock_quantity' => 10,
        ]);

        // HTTP Request rejects foreign supplier, product, godown, and PO item
        $this->actingAs($this->admin)->post('/purchase/grns', [
            'purchase_order_id' => $otherPo->id,
            'supplier_id' => $otherSupplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'purchase_order_item_id' => $otherPoItem->id,
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $otherProduct->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 5,
                'accepted_quantity' => 5,
                'allocations' => [[
                    'godown_id' => $otherGodown->id,
                    'quantity' => 5,
                ]],
            ]],
        ])->assertSessionHasErrors([
            'purchase_order_id',
            'supplier_id',
            'items.0.purchase_order_item_id',
            'items.0.product_id',
            'items.0.allocations.0.godown_id',
        ]);

        // Service rejects mismatched location (binB1 belongs to dye, not main)
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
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
            ], $this->operator);
            $this->fail('Mismatched location_id for godown_id must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Service rejects foreign godown_id
        try {
            $this->grnService->createDraft([
                'company_id' => $this->company->id,
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-06',
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 10,
                    'accepted_quantity' => 10,
                    'allocations' => [[
                        'godown_id' => $otherGodown->id,
                        'quantity' => 10,
                    ]],
                ]],
            ], $this->operator);
            $this->fail('Foreign godown_id must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        $this->assertSame(0, GoodsReceipt::count());
    }

    public function test_cross_unit_po_to_grn_accepted_plus_held_rounding_is_consistent_between_draft_and_post(): void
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

        // PO ordered 0.080001 BALE; GRN receives 2.000026 KG (1.000013 accepted + 1.000013 held)
        // createDraft(): convert(2.000026, KG, BALE) = round(0.08000104, 6) = 0.080001 <= 0.080001 (passes!)
        // post(): round(0.04000052, 6) + round(0.04000052, 6) = 0.040001 + 0.040001 = 0.080002 > 0.080001 (diverges!)
        $po = $this->poService->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->bale->id,
                'ordered_quantity' => 0.080001,
            ]],
        ], $this->operator);
        $po = $this->poService->approve($po, $this->manager);
        $poItem = $po->items->first();

        $draft = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 2.000026,
                'accepted_quantity' => 1.000013,
                'held_quantity' => 1.000013,
                'hold_reason' => 'Boundary check',
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 1.000013,
                ]],
            ]],
        ], $this->operator);

        // If createDraft accepted the receipt against pendingQuantity, post() must not reject the exact same quantities
        $posted = $this->grnService->post($draft, $this->operator);
        $this->assertSame(GoodsReceipt::STATUS_POSTED, $posted->status);
    }

    public function test_auto_generated_package_code_on_grn_does_not_collide_with_existing_inventory_package(): void
    {
        // Manually create an earlier package whose code matches what max(id)+1 would generate next (PKG-000002)
        app(PackageService::class)->create([
            'company_id' => $this->company->id,
            'package_code' => 'PKG-000002',
            'package_type_id' => $this->roll->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 15,
        ], $this->operator->id);

        // Create & post GRN with blank package_code (auto-generated) via HTTP
        $response = $this->actingAs($this->operator)->post('/purchase/grns', [
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'post_now' => '1',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 30,
                'accepted_quantity' => 30,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 30,
                    'packages' => [[
                        'package_code' => '',
                        'package_type_id' => $this->roll->id,
                        'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
                        'quantity' => 30,
                    ]],
                ]],
            ]],
        ]);

        $response->assertRedirect()->assertSessionHas('success');
        $this->assertSame(2, InventoryPackage::count());
        $this->assertSame(1, GoodsReceipt::where('status', GoodsReceipt::STATUS_POSTED)->count());
    }

    public function test_duplicate_package_code_across_draft_grns_and_standard_package_rules(): void
    {
        // Standard package missing standard_quantity -> clean flash error, not 500
        $this->actingAs($this->operator)
            ->from('/purchase/grns/create')
            ->post('/purchase/grns', [
                'supplier_id' => $this->supplier->id,
                'receipt_date' => '2026-12-06',
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                    'product_id' => $this->fabric->id,
                    'unit_id' => $this->m->id,
                    'received_quantity' => 45,
                    'accepted_quantity' => 45,
                    'allocations' => [[
                        'godown_id' => $this->main->id,
                        'quantity' => 45,
                        'packages' => [[
                            'package_code' => 'STD-MISSING',
                            'package_type_id' => $this->roll->id,
                            'quantity_type' => InventoryPackage::QUANTITY_STANDARD,
                            'quantity' => 45,
                        ]],
                    ]],
                ]],
            ])
            ->assertRedirect('/purchase/grns/create')
            ->assertSessionHas('error');

        // Standard package where actual quantity (24.75) differs from declared standard_quantity (25)
        $stdGrn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 24.75,
                'accepted_quantity' => 24.75,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 24.75,
                    'packages' => [[
                        'package_code' => 'BALE-STD-1',
                        'package_type_id' => $this->bale->id,
                        'quantity_type' => InventoryPackage::QUANTITY_STANDARD,
                        'standard_quantity' => 25,
                        'quantity' => 24.75,
                    ]],
                ]],
            ]],
        ], $this->operator);

        $this->grnService->post($stdGrn, $this->operator);
        $pkg = InventoryPackage::where('package_code', 'BALE-STD-1')->firstOrFail();
        $this->assertSame(25.0, $pkg->standard_quantity);
        $this->assertSame(24.75, $pkg->original_quantity);
        $this->assertSame(24.75, $this->stockPosting->onHand($this->company->id, $this->yarn->id));

        // Two draft GRNs specify the same package_code before either is posted
        $draft1 = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 40,
                'accepted_quantity' => 40,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 40,
                    'packages' => [[
                        'package_code' => 'ROLL-DUP-1',
                        'package_type_id' => $this->roll->id,
                        'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
                        'quantity' => 40,
                    ]],
                ]],
            ]],
        ], $this->operator);

        $draft2 = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                'product_id' => $this->fabric->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 35,
                'accepted_quantity' => 35,
                'allocations' => [[
                    'godown_id' => $this->main->id,
                    'quantity' => 35,
                    'packages' => [[
                        'package_code' => 'ROLL-DUP-1',
                        'package_type_id' => $this->roll->id,
                        'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
                        'quantity' => 35,
                    ]],
                ]],
            ]],
        ], $this->operator);

        $this->grnService->post($draft1, $this->operator);

        // Posting draft2 via HTTP returns clean flash error (no 500) and rolls back completely
        $this->actingAs($this->operator)
            ->post("/purchase/grns/{$draft2->id}/post")
            ->assertRedirect("/purchase/grns/{$draft2->id}")
            ->assertSessionHas('error');

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $draft2->fresh()->status);
        $this->assertSame(40.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));
        $this->stockPosting->assertInvariants();
    }

    public function test_multiline_po_full_line_and_partial_held_rejected_line_with_short_close_and_cancel_guards(): void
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
                    'ordered_quantity' => 100,
                ],
            ],
        ], $this->operator);
        $po = $this->poService->approve($po, $this->manager);

        $line1 = $po->items[0];
        $line2 = $po->items[1];

        // Line 1 fully received (50 accepted); Line 2 partially received (30 accepted, 10 held, 10 rejected)
        $grn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [
                [
                    'purchase_order_item_id' => $line1->id,
                    'unit_id' => $this->kg->id,
                    'received_quantity' => 50,
                    'accepted_quantity' => 50,
                    'allocations' => [['godown_id' => $this->main->id, 'quantity' => 50]],
                ],
                [
                    'purchase_order_item_id' => $line2->id,
                    'unit_id' => $this->m->id,
                    'received_quantity' => 50,
                    'accepted_quantity' => 30,
                    'held_quantity' => 10,
                    'rejected_quantity' => 10,
                    'hold_reason' => 'Shade check',
                    'rejection_reason' => 'Selvedge tear',
                    'allocations' => [['godown_id' => $this->main->id, 'quantity' => 30]],
                ],
            ],
        ], $this->operator);

        $this->grnService->post($grn, $this->operator);

        $po->refresh();
        $line1->refresh();
        $line2->refresh();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->status);
        $this->assertSame(PurchaseOrderItem::STATUS_RECEIVED, $line1->status);
        $this->assertSame(0.0, $line1->pendingQuantity());
        $this->assertSame(PurchaseOrderItem::STATUS_PARTIALLY_RECEIVED, $line2->status);
        // Pending = 100 - 30 (accepted) - 10 (held) = 60 (10 rejected stays re-receivable)
        $this->assertSame(60.0, $line2->pendingQuantity());
        $this->assertSame(50.0, $this->stockPosting->onHand($this->company->id, $this->yarn->id));
        $this->assertSame(30.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));
        $this->assertSame(10.0, $this->grnService->heldStockTotal($this->company->id, $this->fabric->id));

        // Stage a draft GRN for remaining 60 on Line 2 before closing
        $pendingDraft = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-07',
            'items' => [[
                'purchase_order_item_id' => $line2->id,
                'unit_id' => $this->m->id,
                'received_quantity' => 60,
                'accepted_quantity' => 60,
                'allocations' => [['godown_id' => $this->main->id, 'quantity' => 60]],
            ]],
        ], $this->operator);

        // Cancel must be blocked once partially received
        try {
            $this->poService->cancel($po, $this->manager);
            $this->fail('Cancel must be refused after receipt.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Short-close transitions PO to closed, preserves Line 1 as received, and closes Line 2
        $closedPo = $this->poService->close($po, $this->manager);
        $this->assertSame(PurchaseOrder::STATUS_CLOSED, $closedPo->status);
        $this->assertSame(PurchaseOrderItem::STATUS_RECEIVED, $line1->fresh()->status);
        $this->assertSame(PurchaseOrderItem::STATUS_CLOSED, $line2->fresh()->status);

        // Pre-existing draft GRN cannot be posted after PO is short-closed
        $this->expectException(PurchaseException::class);
        $this->grnService->post($pendingDraft, $this->operator);
    }

    public function test_two_draft_grns_cannot_over_receive_and_standalone_grn_blocks_supplier_delete(): void
    {
        $po = $this->poService->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 100,
            ]],
        ], $this->operator);
        $po = $this->poService->approve($po, $this->manager);
        $poItem = $po->items->first();

        $draftA = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 60,
                'accepted_quantity' => 60,
                'allocations' => [['godown_id' => $this->main->id, 'quantity' => 60]],
            ]],
        ], $this->operator);

        $draftB = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'purchase_order_item_id' => $poItem->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 60,
                'accepted_quantity' => 60,
                'allocations' => [['godown_id' => $this->main->id, 'quantity' => 60]],
            ]],
        ], $this->operator);

        $this->grnService->post($draftA, $this->operator);

        try {
            $this->grnService->post($draftB, $this->operator);
            $this->fail('Second draft GRN must not over-receive remaining PO pending quantity.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        $this->assertSame(GoodsReceipt::STATUS_DRAFT, $draftB->fresh()->status);
        $this->assertSame(60.0, $this->stockPosting->onHand($this->company->id, $this->yarn->id));

        // Standalone GRN supplier cannot be deleted via SupplierController
        $standaloneSupplier = Supplier::create([
            'company_id' => $this->company->id,
            'code' => 'SUP-SOLO',
            'name' => 'Standalone Supplier',
        ]);

        $standaloneGrn = $this->grnService->createDraft([
            'company_id' => $this->company->id,
            'supplier_id' => $standaloneSupplier->id,
            'receipt_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'received_quantity' => 10,
                'accepted_quantity' => 10,
                'allocations' => [['godown_id' => $this->main->id, 'quantity' => 10]],
            ]],
        ], $this->operator);
        $this->grnService->post($standaloneGrn, $this->operator);

        $this->actingAs($this->admin)
            ->delete("/masters/suppliers/{$standaloneSupplier->id}")
            ->assertSessionHas('error');

        $this->assertNull($standaloneSupplier->fresh()->deleted_at);
        $this->assertTrue($standaloneSupplier->hasChildren());
    }
}
