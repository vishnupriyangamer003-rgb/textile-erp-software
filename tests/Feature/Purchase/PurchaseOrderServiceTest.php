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
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\Purchase\DestinationSuggestionService;
use App\Support\Purchase\PurchaseException;
use App\Support\Purchase\PurchaseOrderService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PurchaseOrderService & DestinationSuggestionService contract (Milestone 5.2).
 */
class PurchaseOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Supplier $supplier;

    private Product $yarn;

    private Product $fabric;

    private Unit $kg;

    private Unit $g;

    private Unit $m;

    private Unit $bale;

    private Unit $roll;

    private User $operator;

    private User $manager;

    private PurchaseOrderService $service;

    private DestinationSuggestionService $suggestions;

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

        $this->service = app(PurchaseOrderService::class);
        $this->suggestions = app(DestinationSuggestionService::class);
    }

    public function test_create_mixed_classifications_update_submit_approve_and_close_lifecycle(): void
    {
        $godown = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main']);
        $location = Location::create(['company_id' => $this->company->id, 'godown_id' => $godown->id, 'code' => 'A-01', 'name' => 'Rack A1']);

        $po = $this->service->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'expected_date' => '2026-12-12',
            'items' => [
                [
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'ordered_quantity' => 100,
                    'target_godown_id' => $godown->id,
                    'target_location_id' => $location->id,
                ],
                [
                    'item_classification' => PurchaseOrderItem::CLASS_DIRECT_FINISHED,
                    'product_id' => $this->fabric->id,
                    'unit_id' => $this->m->id,
                    'ordered_quantity' => 250,
                ],
                [
                    'item_classification' => PurchaseOrderItem::CLASS_STAGE_MATERIAL,
                    'product_id' => $this->fabric->id,
                    'unit_id' => $this->m->id,
                    'ordered_quantity' => 50,
                ],
            ],
        ], $this->operator);

        $this->assertSame('PO-000001', $po->po_number);
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $po->status);
        $this->assertCount(3, $po->items);
        $this->assertSame(100.0, $po->items[0]->stock_quantity);

        // Draft update replaces items
        $po = $this->service->update($po, [
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'reference' => 'REQ-77',
            'items' => [
                [
                    'item_classification' => PurchaseOrderItem::CLASS_PACKAGING,
                    'product_id' => $this->yarn->id,
                    'unit_id' => $this->kg->id,
                    'ordered_quantity' => 75,
                ],
            ],
        ], $this->operator);

        $this->assertCount(1, $po->items);
        $this->assertSame('REQ-77', $po->reference);
        $this->assertSame(75.0, $po->items[0]->ordered_quantity);

        // Submit -> Approve -> Close
        $po = $this->service->submit($po, $this->operator);
        $this->assertSame(PurchaseOrder::STATUS_SUBMITTED, $po->status);
        $this->assertSame($this->operator->id, $po->submitted_by);

        $po = $this->service->approve($po, $this->manager);
        $this->assertSame(PurchaseOrder::STATUS_APPROVED, $po->status);
        $this->assertSame($this->manager->id, $po->approved_by);

        // Cannot edit once approved
        try {
            $this->service->update($po, [
                'supplier_id' => $this->supplier->id,
                'order_date' => '2026-12-06',
                'items' => [
                    [
                        'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                        'product_id' => $this->yarn->id,
                        'unit_id' => $this->kg->id,
                        'ordered_quantity' => 10,
                    ],
                ],
            ], $this->operator);
            $this->fail('Editing a non-draft PO must fail.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        $po = $this->service->close($po, $this->manager);
        $this->assertSame(PurchaseOrder::STATUS_CLOSED, $po->status);
        $this->assertSame(PurchaseOrderItem::STATUS_CLOSED, $po->items[0]->status);
    }

    public function test_cancel_succeeds_before_receipts_and_is_blocked_once_grn_exists(): void
    {
        $po1 = $this->service->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 40,
            ]],
        ], $this->operator);

        $po1 = $this->service->approve($po1, $this->manager);
        $po1 = $this->service->cancel($po1, $this->manager);
        $this->assertSame(PurchaseOrder::STATUS_CANCELLED, $po1->status);
        $this->assertSame(PurchaseOrderItem::STATUS_CANCELLED, $po1->items[0]->status);

        $po2 = $this->service->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 40,
            ]],
        ], $this->operator);
        $po2 = $this->service->approve($po2, $this->manager);

        GoodsReceipt::create([
            'company_id' => $this->company->id,
            'grn_number' => 'GRN-000001',
            'purchase_order_id' => $po2->id,
            'supplier_id' => $this->supplier->id,
            'receipt_date' => '2026-12-06',
        ]);

        $this->expectException(PurchaseException::class);
        $this->service->cancel($po2, $this->manager);
    }

    public function test_resolve_stock_unit_enforces_packaging_and_unit_drift_guards(): void
    {
        // 1. Without ProductUnitSetting, packaging unit (BALE) is refused
        try {
            $this->service->resolveStockUnit($this->company->id, $this->yarn, $this->bale->id);
            $this->fail('Packaging unit without ProductUnitSetting must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // 2. First PO in KG sets implicit baseline; second PO in G (without ProductUnitSetting) triggers unit drift
        $this->service->create([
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

        try {
            $this->service->resolveStockUnit($this->company->id, $this->yarn, $this->g->id);
            $this->fail('Unit drift without ProductUnitSetting must be refused.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // 3. Once ProductUnitSetting + ProductUnitConversion are configured, ordering in BALE converts to KG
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

        $poBale = $this->service->create([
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

        $this->assertSame(4.0, $poBale->items[0]->ordered_quantity);
        $this->assertSame(100.0, $poBale->items[0]->stock_quantity);
    }

    public function test_line_validation_rejects_foreign_or_inactive_masters_and_mismatched_variant(): void
    {
        $otherCompany = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);
        $otherType = ProductType::create(['company_id' => $otherCompany->id, 'code' => 'YRN', 'name' => 'Yarn']);
        $otherProduct = Product::create(['company_id' => $otherCompany->id, 'product_type_id' => $otherType->id, 'code' => 'OTH', 'name' => 'Other']);

        $fabricVariant = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'sku' => 'POP1-BLUE',
            'name' => 'Blue',
            'combination' => [],
            'combo_hash' => sha1('blue'),
        ]);

        // Foreign product rejected
        try {
            $this->service->create([
                'company_id' => $this->company->id,
                'supplier_id' => $this->supplier->id,
                'order_date' => '2026-12-06',
                'items' => [[
                    'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                    'product_id' => $otherProduct->id,
                    'unit_id' => $this->kg->id,
                    'ordered_quantity' => 10,
                ]],
            ], $this->operator);
            $this->fail('Foreign product must be rejected.');
        } catch (PurchaseException) {
            $this->assertTrue(true);
        }

        // Variant belonging to fabric rejected on yarn line
        $this->expectException(PurchaseException::class);
        $this->service->create([
            'company_id' => $this->company->id,
            'supplier_id' => $this->supplier->id,
            'order_date' => '2026-12-06',
            'items' => [[
                'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
                'product_id' => $this->yarn->id,
                'product_variant_id' => $fabricVariant->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 10,
            ]],
        ], $this->operator);
    }

    public function test_destination_suggestion_priority_tiers_and_override_rule(): void
    {
        // Tier 5: none when no godowns exist
        $none = $this->suggestions->suggest($this->company->id, $this->yarn, PurchaseOrderItem::CLASS_RAW_MATERIAL);
        $this->assertSame(['godown_id' => null, 'location_id' => null, 'rule' => 'none'], $none);
        $this->assertFalse($this->suggestions->isOverride(null, null, 99, null));

        // Tier 4: company_fallback (first active godown when neither MAIN nor DYE exists)
        $aux = Godown::create(['company_id' => $this->company->id, 'code' => 'AUX', 'name' => 'Aux Store']);
        $fallback = $this->suggestions->suggest($this->company->id, $this->yarn, PurchaseOrderItem::CLASS_RAW_MATERIAL);
        $this->assertSame(['godown_id' => $aux->id, 'location_id' => null, 'rule' => 'company_fallback'], $fallback);

        // Tier 3: classification_default (MAIN for raw/finished, DYE for stage_material)
        $main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $dye = Godown::create(['company_id' => $this->company->id, 'code' => 'DYE', 'name' => 'Dyeing Store']);
        $binA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $main->id, 'code' => 'A-01', 'name' => 'Rack A1']);
        $binA2 = Location::create(['company_id' => $this->company->id, 'godown_id' => $main->id, 'code' => 'A-02', 'name' => 'Rack A2']);

        $rawSug = $this->suggestions->suggest($this->company->id, $this->yarn, PurchaseOrderItem::CLASS_RAW_MATERIAL);
        $this->assertSame(['godown_id' => $main->id, 'location_id' => null, 'rule' => 'classification_default'], $rawSug);

        $stageSug = $this->suggestions->suggest($this->company->id, $this->fabric, PurchaseOrderItem::CLASS_STAGE_MATERIAL);
        $this->assertSame(['godown_id' => $dye->id, 'location_id' => null, 'rule' => 'classification_default'], $stageSug);

        // Refinement vs Override: when suggestedLocationId is null, picking A-01 inside MAIN is NOT an override
        $this->assertFalse($this->suggestions->isOverride($main->id, null, $main->id, $binA1->id));
        // Picking DYE instead of MAIN IS an override
        $this->assertTrue($this->suggestions->isOverride($main->id, null, $dye->id, null));

        // Tier 2: product_default beats classification_default
        $this->yarn->update(['default_godown_id' => $main->id, 'default_location_id' => $binA1->id]);
        $prodSug = $this->suggestions->suggest($this->company->id, $this->yarn->fresh(), PurchaseOrderItem::CLASS_STAGE_MATERIAL);
        $this->assertSame(['godown_id' => $main->id, 'location_id' => $binA1->id, 'rule' => 'product_default'], $prodSug);

        // When suggestedLocationId is A-01, changing to A-02 or null IS an override
        $this->assertFalse($this->suggestions->isOverride($main->id, $binA1->id, $main->id, $binA1->id));
        $this->assertTrue($this->suggestions->isOverride($main->id, $binA1->id, $main->id, $binA2->id));
        $this->assertTrue($this->suggestions->isOverride($main->id, $binA1->id, $main->id, null));

        // Tier 1: po_line_target beats product_default
        $poItem = new PurchaseOrderItem([
            'target_godown_id' => $dye->id,
            'target_location_id' => null,
        ]);
        $poSug = $this->suggestions->suggest($this->company->id, $this->yarn->fresh(), PurchaseOrderItem::CLASS_RAW_MATERIAL, $poItem);
        $this->assertSame(['godown_id' => $dye->id, 'location_id' => null, 'rule' => 'po_line_target'], $poSug);
    }
}
