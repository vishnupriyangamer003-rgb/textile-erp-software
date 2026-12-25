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
use App\Models\GoodsReceiptAllocation;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Purchase & GRN schema, model, audit, and delete-guard contract (Milestone 5.1).
 */
class PurchaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private Supplier $supplierA;

    private Product $productA;

    private Unit $kg;

    private Unit $roll;

    private Godown $godownA;

    private Location $locationA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->companyA = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->companyB = Company::create(['name' => 'Beta Mills', 'code' => 'BT']);

        $this->supplierA = Supplier::create([
            'company_id' => $this->companyA->id,
            'code' => 'SUP-01',
            'name' => 'Kovai Spinners',
        ]);

        $type = ProductType::create([
            'company_id' => $this->companyA->id,
            'code' => 'YRN',
            'name' => 'Yarn',
        ]);

        $this->godownA = Godown::create([
            'company_id' => $this->companyA->id,
            'code' => 'MAIN',
            'name' => 'Main Store',
        ]);

        $this->locationA = Location::create([
            'company_id' => $this->companyA->id,
            'godown_id' => $this->godownA->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        $this->productA = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $type->id,
            'code' => 'COM40',
            'name' => 'Combed 40s Yarn',
            'default_godown_id' => $this->godownA->id,
            'default_location_id' => $this->locationA->id,
        ]);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();
    }

    private function adminOf(Company $company): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $company->id])->save();
        $user->assignRole('admin');

        return $user;
    }

    public function test_purchase_tables_and_product_defaults_exist_without_finance_columns(): void
    {
        foreach ([
            'purchase_orders',
            'purchase_order_items',
            'goods_receipts',
            'goods_receipt_items',
            'goods_receipt_allocations',
            'goods_receipt_packages',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} table must exist");

            foreach (['price', 'unit_price', 'rate', 'amount', 'total_amount', 'tax', 'gst', 'discount'] as $forbidden) {
                $this->assertFalse(
                    Schema::hasColumn($table, $forbidden),
                    "{$table} must not contain finance column {$forbidden}",
                );
            }
        }

        $this->assertTrue(Schema::hasColumns('products', ['default_godown_id', 'default_location_id']));
        $this->assertTrue($this->productA->defaultGodown->is($this->godownA));
        $this->assertTrue($this->productA->defaultLocation->is($this->locationA));
    }

    public function test_po_and_grn_numbers_are_unique_per_company_and_company_scoped(): void
    {
        $poA = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $this->supplierA->id,
            'order_date' => '2026-12-06',
        ]);

        $supplierB = Supplier::create([
            'company_id' => $this->companyB->id,
            'code' => 'SUP-01',
            'name' => 'Other Vendor',
        ]);

        // Same PO number in another company is allowed
        PurchaseOrder::create([
            'company_id' => $this->companyB->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $supplierB->id,
            'order_date' => '2026-12-06',
        ]);

        $this->assertSame(1, PurchaseOrder::forCompany($this->companyA->id)->count());
        $this->assertSame(0, PurchaseOrder::forCompany(null)->count());
        $this->assertFalse($poA->hasChildren());

        // Same PO number in same company is rejected
        $this->expectException(QueryException::class);
        PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000001',
            'supplier_id' => $this->supplierA->id,
            'order_date' => '2026-12-06',
        ]);
    }

    public function test_purchase_order_item_classifications_and_pending_quantity_math(): void
    {
        $this->assertSame([
            'direct_finished',
            'raw_material',
            'stage_material',
            'packaging',
            'consumable',
            'spare_part',
            'other',
        ], PurchaseOrderItem::CLASSIFICATIONS);

        $po = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000010',
            'supplier_id' => $this->supplierA->id,
            'order_date' => '2026-12-06',
        ]);

        $item = PurchaseOrderItem::create([
            'company_id' => $this->companyA->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 100,
            'stock_quantity' => 100,
            'received_quantity' => 70,
            'accepted_quantity' => 45,
            'rejected_quantity' => 15,
            'held_quantity' => 10,
        ]);

        // Rejected qty does NOT reduce pending; accepted + held DO reduce pending: 100 - 45 - 10 = 45
        $this->assertSame(45.0, $item->pendingQuantity());

        // Never returns negative even if data exceeds ordered
        $item->accepted_quantity = 95;
        $item->held_quantity = 10;
        $this->assertSame(0.0, $item->pendingQuantity());
    }

    public function test_foreign_keys_restrict_transactional_deletes_and_null_product_defaults(): void
    {
        $po = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000020',
            'supplier_id' => $this->supplierA->id,
            'order_date' => '2026-12-06',
        ]);

        $poItem = PurchaseOrderItem::create([
            'company_id' => $this->companyA->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 50,
            'stock_quantity' => 50,
            'target_godown_id' => $this->godownA->id,
            'target_location_id' => $this->locationA->id,
        ]);

        $grn = GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'grn_number' => 'GRN-000020',
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplierA->id,
            'receipt_date' => '2026-12-06',
        ]);

        $this->assertTrue($po->hasChildren());

        $grnItem = GoodsReceiptItem::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_id' => $grn->id,
            'purchase_order_item_id' => $poItem->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'stock_unit_id' => $this->kg->id,
            'received_quantity' => 25,
            'accepted_quantity' => 25,
            'accepted_stock_quantity' => 25,
        ]);

        $allocation = GoodsReceiptAllocation::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_item_id' => $grnItem->id,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
            'quantity' => 25,
            'stock_quantity' => 25,
        ]);

        GoodsReceiptPackage::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_item_id' => $grnItem->id,
            'goods_receipt_allocation_id' => $allocation->id,
            'package_code' => 'PKG-001',
            'package_type_id' => $this->roll->id,
            'quantity_type' => 'actual',
            'quantity' => 25,
        ]);

        // Transactional FKs block DB-level delete
        foreach ([
            fn () => $this->supplierA->forceDelete(),
            fn () => $this->productA->delete(),
            fn () => $this->kg->delete(),
            fn () => $this->roll->delete(),
            fn () => $this->locationA->delete(),
            fn () => $this->godownA->delete(),
            fn () => $po->forceDelete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected QueryException due to restrictOnDelete FK.');
            } catch (QueryException) {
                $this->assertTrue(true);
            }
        }

        // Nullable default_godown_id / default_location_id null out cleanly when an unreferenced godown/location is deleted
        $tempGodown = Godown::create(['company_id' => $this->companyA->id, 'code' => 'TMP', 'name' => 'Temp']);
        $tempLocation = Location::create(['company_id' => $this->companyA->id, 'godown_id' => $tempGodown->id, 'code' => 'T-1', 'name' => 'Temp Bin']);

        $this->productA->update([
            'default_godown_id' => $tempGodown->id,
            'default_location_id' => $tempLocation->id,
        ]);

        $tempLocation->delete();
        $this->assertNull($this->productA->fresh()->default_location_id);

        $tempGodown->delete();
        $this->assertNull($this->productA->fresh()->default_godown_id);
    }

    public function test_controller_delete_guards_block_referenced_product_godown_location_and_unit(): void
    {
        $admin = $this->adminOf($this->companyA);

        $po = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000030',
            'supplier_id' => $this->supplierA->id,
            'order_date' => '2026-12-06',
        ]);

        $poItem = PurchaseOrderItem::create([
            'company_id' => $this->companyA->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_PACKAGING,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 10,
            'stock_quantity' => 10,
        ]);

        $grn = GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'grn_number' => 'GRN-000030',
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplierA->id,
            'receipt_date' => '2026-12-06',
        ]);

        $grnItem = GoodsReceiptItem::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_id' => $grn->id,
            'purchase_order_item_id' => $poItem->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_PACKAGING,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'stock_unit_id' => $this->kg->id,
            'received_quantity' => 10,
            'accepted_quantity' => 10,
            'accepted_stock_quantity' => 10,
        ]);

        $allocation = GoodsReceiptAllocation::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_item_id' => $grnItem->id,
            'godown_id' => $this->godownA->id,
            'location_id' => $this->locationA->id,
            'quantity' => 10,
            'stock_quantity' => 10,
        ]);

        $customPkgUnit = Unit::create([
            'unit_category_id' => $this->roll->unit_category_id,
            'code' => 'CRATE',
            'name' => 'Crate',
            'symbol' => 'crt',
        ]);

        GoodsReceiptPackage::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_item_id' => $grnItem->id,
            'goods_receipt_allocation_id' => $allocation->id,
            'package_code' => 'CRT-1',
            'package_type_id' => $customPkgUnit->id,
            'quantity_type' => 'actual',
            'quantity' => 10,
        ]);

        // Product delete blocked via ProductController
        $this->actingAs($admin)
            ->delete("/masters/products/{$this->productA->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($this->productA->fresh());

        // Also verify StockBalance blocks ProductController::destroy() even without PO/GRN
        $stockProduct = Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $this->productA->product_type_id,
            'code' => 'STK1',
            'name' => 'Stock Only Product',
        ]);
        StockBalance::create([
            'company_id' => $this->companyA->id,
            'product_id' => $stockProduct->id,
            'godown_id' => $this->godownA->id,
            'quantity' => 5,
        ]);
        $this->actingAs($admin)
            ->delete("/masters/products/{$stockProduct->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($stockProduct->fresh());

        // Location & Godown delete blocked via GodownController due to GoodsReceiptAllocation
        $this->actingAs($admin)
            ->delete("/inventory/locations/{$this->locationA->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($this->locationA->fresh());

        $this->actingAs($admin)
            ->delete("/inventory/godowns/{$this->godownA->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($this->godownA->fresh());

        // Custom package unit delete blocked via UnitController due to GoodsReceiptPackage
        $this->actingAs($admin)
            ->delete("/units/{$customPkgUnit->id}")
            ->assertSessionHas('error');
        $this->assertNotNull($customPkgUnit->fresh());
    }

    public function test_all_six_purchase_models_are_registered_in_audit_config_and_emit_audit_logs(): void
    {
        $expected = [
            PurchaseOrder::class => 'purchase_order',
            PurchaseOrderItem::class => 'purchase_order_item',
            GoodsReceipt::class => 'goods_receipt',
            GoodsReceiptItem::class => 'goods_receipt_item',
            GoodsReceiptAllocation::class => 'goods_receipt_allocation',
            GoodsReceiptPackage::class => 'goods_receipt_package',
        ];

        $auditable = config('audit.auditable', []);
        $morphMap = config('audit.morph_map', []);

        foreach ($expected as $class => $alias) {
            $this->assertContains($class, $auditable);
            $this->assertSame($alias, $morphMap[$class] ?? null);
        }

        $admin = $this->adminOf($this->companyA);
        $this->actingAs($admin);

        $po = PurchaseOrder::create([
            'company_id' => $this->companyA->id,
            'po_number' => 'PO-000040',
            'supplier_id' => $this->supplierA->id,
            'order_date' => '2026-12-06',
        ]);

        $poItem = PurchaseOrderItem::create([
            'company_id' => $this->companyA->id,
            'purchase_order_id' => $po->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'ordered_quantity' => 10,
            'stock_quantity' => 10,
        ]);

        $grn = GoodsReceipt::create([
            'company_id' => $this->companyA->id,
            'grn_number' => 'GRN-000040',
            'purchase_order_id' => $po->id,
            'supplier_id' => $this->supplierA->id,
            'receipt_date' => '2026-12-06',
        ]);

        $grnItem = GoodsReceiptItem::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_id' => $grn->id,
            'purchase_order_item_id' => $poItem->id,
            'line_no' => 1,
            'item_classification' => PurchaseOrderItem::CLASS_RAW_MATERIAL,
            'product_id' => $this->productA->id,
            'unit_id' => $this->kg->id,
            'stock_unit_id' => $this->kg->id,
            'received_quantity' => 10,
            'accepted_quantity' => 10,
            'accepted_stock_quantity' => 10,
        ]);

        $allocation = GoodsReceiptAllocation::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_item_id' => $grnItem->id,
            'godown_id' => $this->godownA->id,
            'quantity' => 10,
            'stock_quantity' => 10,
        ]);

        $pkg = GoodsReceiptPackage::create([
            'company_id' => $this->companyA->id,
            'goods_receipt_item_id' => $grnItem->id,
            'goods_receipt_allocation_id' => $allocation->id,
            'package_code' => 'PKG-AUD-1',
            'package_type_id' => $this->roll->id,
            'quantity_type' => 'actual',
            'quantity' => 10,
        ]);

        foreach ([$po, $poItem, $grn, $grnItem, $allocation, $pkg] as $model) {
            $this->assertSame(1, AuditLog::forModel($model)->count(), get_class($model).' must emit an audit row');
        }
    }
}
