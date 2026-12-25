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

namespace Tests\Feature\Sales;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Godown;
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use App\Support\Sales\DispatchService;
use App\Support\Sales\SalesAllocationService;
use App\Support\Sales\SalesException;
use App\Support\Sales\SalesOrderService;
use App\Support\Units\PackageService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DispatchService invariants: allocated release+issue ordering, unallocated
 * capacity guards, atomic package partial issue, rollback, and SO rollup
 * (Phase 8, M8.2).
 */
class DispatchServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Product $fabric;

    private Godown $main;

    private Location $rackA1;

    private Location $rackA2;

    private Unit $m;

    private Unit $roll;

    private User $operator;

    private User $manager;

    private SalesOrderService $orders;

    private SalesAllocationService $allocations;

    private DispatchService $dispatches;

    private StockPostingService $stockPosting;

    private PackageService $packages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AL']);
        $this->customer = Customer::create([
            'company_id' => $this->company->id,
            'code' => 'CUS-01',
            'name' => 'Anand Knits',
        ]);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->fabric = Product::create(['company_id' => $this->company->id, 'product_type_id' => $type->id, 'code' => 'POP1', 'name' => 'Cotton Poplin']);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->rackA1 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-01', 'name' => 'Rack A1']);
        $this->rackA2 = Location::create(['company_id' => $this->company->id, 'godown_id' => $this->main->id, 'code' => 'A-02', 'name' => 'Rack A2']);

        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->roll = Unit::where('code', 'ROLL')->firstOrFail();

        $this->operator = User::factory()->create();
        $this->operator->forceFill(['company_id' => $this->company->id])->save();
        $this->operator->assignRole('operator');

        $this->manager = User::factory()->create();
        $this->manager->forceFill(['company_id' => $this->company->id])->save();
        $this->manager->assignRole('manager');

        $this->orders = app(SalesOrderService::class);
        $this->allocations = app(SalesAllocationService::class);
        $this->dispatches = app(DispatchService::class);
        $this->stockPosting = app(StockPostingService::class);
        $this->packages = app(PackageService::class);
    }

    public function test_allocated_dispatch_atomically_releases_then_issues_and_updates_so_progress(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA2->id,
            'quantity' => 45,
        ]);

        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 60]],
        ], $this->operator), $this->manager);
        $soItem = $so->items->first();

        $allocation = $this->allocations->allocate($soItem, [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA2->id,
            'quantity' => 30,
        ], $this->operator);

        // Before dispatch: on_hand=45, reserved=30, available=15
        $draft = $this->dispatches->createDraft([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'dispatch_date' => '2026-12-08',
            'items' => [[
                'sales_order_item_id' => $soItem->id,
                'sales_allocation_id' => $allocation->id,
                'unit_id' => $this->m->id,
                'dispatched_quantity' => 15,
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA2->id,
            ]],
        ], $this->operator);

        $this->assertSame('DSP-000001', $draft->dispatch_number);
        $this->assertSame(Dispatch::STATUS_DRAFT, $draft->status);

        $posted = $this->dispatches->post($draft, $this->operator);

        $this->assertSame(Dispatch::STATUS_POSTED, $posted->status);
        $this->assertNotNull($posted->items[0]->stock_movement_id);
        $this->assertSame(StockMovement::TYPE_OUTWARD, $posted->items[0]->stockMovement->movement_type);

        // After allocated dispatch of 15: on_hand=30, reserved=15, available=15 (preserved!)
        $this->assertSame(30.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id, null, $this->main->id, $this->rackA2->id));
        $this->assertSame(15.0, $this->stockPosting->reserved($this->company->id, $this->fabric->id, null, $this->main->id, $this->rackA2->id));
        $this->assertSame(15.0, $this->stockPosting->available($this->company->id, $this->fabric->id, null, $this->main->id, $this->rackA2->id));

        $allocation->refresh();
        $soItem->refresh();
        $so->refresh();

        $this->assertSame(15.0, $allocation->dispatched_stock_quantity);
        $this->assertSame(15.0, $allocation->remainingQuantity());
        $this->assertSame(SalesAllocation::STATUS_PARTIALLY_DISPATCHED, $allocation->status);
        $this->assertSame(15.0, $soItem->dispatched_stock_quantity);
        $this->assertSame(SalesOrderItem::STATUS_PARTIALLY_DISPATCHED, $soItem->status);
        $this->assertSame(SalesOrder::STATUS_PARTIALLY_DISPATCHED, $so->status);
        $this->stockPosting->assertInvariants();

        // Double post refused; posted delete refused
        try {
            $this->dispatches->post($posted, $this->operator);
            $this->fail('Double-posting a dispatch must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        try {
            $this->dispatches->destroy($posted);
            $this->fail('Deleting a posted dispatch must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }
    }

    public function test_unallocated_dispatch_cannot_consume_allocated_capacity_and_package_dispatch_reconciles(): void
    {
        // Stock: 30 M loose at A-02, plus 40 M in Roll R-1 at A-01
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA2->id,
            'quantity' => 30,
        ]);

        $pkg = $this->packages->create([
            'company_id' => $this->company->id,
            'package_code' => 'R-SAL-1',
            'package_type_id' => $this->roll->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 40,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ], $this->operator->id);

        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'package_id' => $pkg->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 40,
        ]);

        // SO for 50 M; allocate 30 M at A-02 -> unallocatedRemainingToDispatch = 20 M
        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 50]],
        ], $this->operator), $this->manager);
        $soItem = $so->items->first();

        $alloc = $this->allocations->allocate($soItem, [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA2->id,
            'quantity' => 30,
        ], $this->operator);

        // Attempting unallocated dispatch of 25 M (> 20 M unallocatedRemaining) is blocked
        try {
            $this->dispatches->createDraft([
                'company_id' => $this->company->id,
                'sales_order_id' => $so->id,
                'dispatch_date' => '2026-12-08',
                'items' => [[
                    'sales_order_item_id' => $soItem->id,
                    'unit_id' => $this->m->id,
                    'dispatched_quantity' => 25,
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA1->id,
                    'inventory_package_id' => $pkg->id,
                ]],
            ], $this->operator);
            $this->fail('Unallocated dispatch exceeding unallocatedRemainingToDispatch must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Dispatch 20 M unallocated from Roll R-1 + 30 M allocated from A-02 -> SO becomes fully dispatched
        $fullDispatch = $this->dispatches->createDraft([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'dispatch_date' => '2026-12-08',
            'items' => [
                [
                    'sales_order_item_id' => $soItem->id,
                    'unit_id' => $this->m->id,
                    'dispatched_quantity' => 20,
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA1->id,
                    'inventory_package_id' => $pkg->id,
                ],
                [
                    'sales_order_item_id' => $soItem->id,
                    'sales_allocation_id' => $alloc->id,
                    'unit_id' => $this->m->id,
                    'dispatched_quantity' => 30,
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA2->id,
                ],
            ],
        ], $this->operator);

        $this->dispatches->post($fullDispatch, $this->operator);

        $pkg->refresh();
        $so->refresh();
        $soItem->refresh();
        $alloc->refresh();

        $this->assertSame(20.0, $pkg->available_quantity);
        $this->assertTrue($this->packages->reconciles($pkg));
        $this->assertSame(SalesAllocation::STATUS_DISPATCHED, $alloc->status);
        $this->assertSame(50.0, $soItem->dispatched_stock_quantity);
        $this->assertSame(SalesOrderItem::STATUS_DISPATCHED, $soItem->status);
        $this->assertSame(SalesOrder::STATUS_DISPATCHED, $so->status);
        $this->stockPosting->assertInvariants();
    }

    public function test_aggregate_multiline_draft_guard_and_atomic_rollback_on_post_failure(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
        ]);

        $pkg = $this->packages->create([
            'company_id' => $this->company->id,
            'package_code' => 'R-SAL-ROLLBACK',
            'package_type_id' => $this->roll->id,
            'product_id' => $this->fabric->id,
            'stock_unit_id' => $this->m->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 20,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
        ], $this->operator->id);

        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 40]],
        ], $this->operator), $this->manager);
        $soItem = $so->items->first();

        // Sibling lines sharing same SO item (25 + 20 = 45 > 40) refused at draft creation
        try {
            $this->dispatches->createDraft([
                'company_id' => $this->company->id,
                'sales_order_id' => $so->id,
                'dispatch_date' => '2026-12-08',
                'items' => [
                    [
                        'sales_order_item_id' => $soItem->id,
                        'unit_id' => $this->m->id,
                        'dispatched_quantity' => 25,
                        'godown_id' => $this->main->id,
                        'location_id' => $this->rackA1->id,
                    ],
                    [
                        'sales_order_item_id' => $soItem->id,
                        'unit_id' => $this->m->id,
                        'dispatched_quantity' => 20,
                        'godown_id' => $this->main->id,
                        'location_id' => $this->rackA1->id,
                    ],
                ],
            ], $this->operator);
            $this->fail('Aggregate sibling lines exceeding SO line remaining must be refused.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Stage a valid draft with line 1 (package 15 M) and line 2 (25 M at rackA2 which has 0 stock -> post fails)
        $alloc = $this->allocations->allocate($soItem, [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 15,
        ], $this->operator);

        $failingDraft = $this->dispatches->createDraft([
            'company_id' => $this->company->id,
            'sales_order_id' => $so->id,
            'dispatch_date' => '2026-12-08',
            'items' => [
                [
                    'sales_order_item_id' => $soItem->id,
                    'sales_allocation_id' => $alloc->id,
                    'unit_id' => $this->m->id,
                    'dispatched_quantity' => 15,
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA1->id,
                    'inventory_package_id' => $pkg->id,
                ],
                [
                    'sales_order_item_id' => $soItem->id,
                    'unit_id' => $this->m->id,
                    'dispatched_quantity' => 25,
                    'godown_id' => $this->main->id,
                    'location_id' => $this->rackA2->id, // 0 stock here!
                ],
            ],
        ], $this->operator);

        try {
            $this->dispatches->post($failingDraft, $this->operator);
            $this->fail('Posting line 2 with zero stock at rackA2 must abort and roll back line 1.');
        } catch (InventoryException) {
            $this->assertTrue(true);
        }

        // Line 1 package, allocation, SO item, and stock balance must be 100% rolled back
        $this->assertSame(Dispatch::STATUS_DRAFT, $failingDraft->fresh()->status);
        $this->assertSame(20.0, $pkg->fresh()->available_quantity);
        $this->assertTrue($this->packages->reconciles($pkg->fresh()));
        $this->assertSame(15.0, $alloc->fresh()->remainingQuantity());
        $this->assertSame(SalesAllocation::STATUS_ACTIVE, $alloc->fresh()->status);
        $this->assertSame(0.0, $soItem->fresh()->dispatched_stock_quantity);
        $this->assertSame(50.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id, null, $this->main->id, $this->rackA1->id));
        $this->assertSame(15.0, $this->stockPosting->reserved($this->company->id, $this->fabric->id, null, $this->main->id, $this->rackA1->id));
        $this->stockPosting->assertInvariants();
    }
}
