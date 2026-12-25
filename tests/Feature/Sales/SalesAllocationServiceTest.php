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
use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SalesAllocation;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use App\Support\Sales\SalesAllocationService;
use App\Support\Sales\SalesException;
use App\Support\Sales\SalesOrderService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SalesAllocationService invariants & ReservationController reconciliation
 * guard (Phase 8, M8.2).
 */
class SalesAllocationServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Customer $customer;

    private Product $fabric;

    private Godown $main;

    private Location $rackA1;

    private Unit $m;

    private Unit $cm;

    private User $operator;

    private User $manager;

    private SalesOrderService $orders;

    private SalesAllocationService $allocations;

    private StockPostingService $stockPosting;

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

        $this->m = Unit::where('code', 'M')->firstOrFail();
        $this->cm = Unit::where('code', 'CM')->firstOrFail();

        $this->operator = User::factory()->create();
        $this->operator->forceFill(['company_id' => $this->company->id])->save();
        $this->operator->assignRole('operator');

        $this->manager = User::factory()->create();
        $this->manager->forceFill(['company_id' => $this->company->id])->save();
        $this->manager->assignRole('manager');

        $this->orders = app(SalesOrderService::class);
        $this->allocations = app(SalesAllocationService::class);
        $this->stockPosting = app(StockPostingService::class);
    }

    public function test_allocate_and_release_update_stock_reservations_and_preserve_invariants(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
        ]);

        $so = $this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 40]],
        ], $this->operator);
        $so = $this->orders->confirm($so, $this->manager);
        $item = $so->items->first();

        // Cross-unit allocate: 2500 CM = 25 M
        $allocation = $this->allocations->allocate($item, [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'unit_id' => $this->cm->id,
            'quantity' => 2500,
        ], $this->operator);

        $this->assertSame(SalesAllocation::STATUS_ACTIVE, $allocation->status);
        $this->assertSame(25.0, $allocation->allocated_stock_quantity);
        $this->assertSame(25.0, $allocation->remainingQuantity());
        $this->assertNotNull($allocation->reserve_movement_id);
        $this->assertSame(StockMovement::TYPE_RESERVE, $allocation->reserveMovement->movement_type);

        $this->assertSame(50.0, $this->stockPosting->onHand($this->company->id, $this->fabric->id));
        $this->assertSame(25.0, $this->stockPosting->reserved($this->company->id, $this->fabric->id));
        $this->assertSame(25.0, $this->stockPosting->available($this->company->id, $this->fabric->id));
        $this->assertSame(15.0, $item->fresh()->remainingToAllocate());

        // Partial release (10 M)
        $allocation = $this->allocations->release($allocation, 10, $this->operator, 'Partial unreserve');
        $this->assertSame(SalesAllocation::STATUS_ACTIVE, $allocation->status);
        $this->assertSame(15.0, $allocation->remainingQuantity());
        $this->assertSame(15.0, $this->stockPosting->reserved($this->company->id, $this->fabric->id));
        $this->assertSame(35.0, $this->stockPosting->available($this->company->id, $this->fabric->id));

        // Full release of remaining 15 M
        $allocation = $this->allocations->release($allocation, 15, $this->operator);
        $this->assertSame(SalesAllocation::STATUS_RELEASED, $allocation->status);
        $this->assertSame(0.0, $allocation->remainingQuantity());
        $this->assertSame(0.0, $this->stockPosting->reserved($this->company->id, $this->fabric->id));
        $this->assertSame(50.0, $this->stockPosting->available($this->company->id, $this->fabric->id));
        $this->stockPosting->assertInvariants();
    }

    public function test_over_allocation_against_so_line_or_address_availability_is_blocked(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 80,
        ]);

        // SO1 for 30 M; SO2 for 60 M
        $so1 = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 30]],
        ], $this->operator), $this->manager);

        $so2 = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 60]],
        ], $this->operator), $this->manager);

        // Over-allocation beyond SO1 line (35 > 30) blocked by SalesException
        try {
            $this->allocations->allocate($so1->items[0], [
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA1->id,
                'quantity' => 35,
            ], $this->operator);
            $this->fail('Over-allocation beyond SO line capacity must be blocked.');
        } catch (SalesException) {
            $this->assertTrue(true);
        }

        // Allocate full 30 M on SO1 -> leaves 50 M available at MAIN/A-01
        $this->allocations->allocate($so1->items[0], [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 30,
        ], $this->operator);

        // Sequential second allocation on SO2 for 55 M (> 50 M available) fails cleanly
        try {
            $this->allocations->allocate($so2->items[0], [
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA1->id,
                'quantity' => 55,
            ], $this->operator);
            $this->fail('Over-allocation beyond address available stock must be blocked.');
        } catch (InventoryException) {
            $this->assertTrue(true);
        }

        // Remaining 50 M succeeds; then a subsequent 1 M allocation fails
        $this->allocations->allocate($so2->items[0], [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
        ], $this->operator);

        $this->assertSame(0.0, $this->stockPosting->available($this->company->id, $this->fabric->id));

        $this->expectException(InventoryException::class);
        $this->allocations->allocate($so2->items[0], [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 1,
        ], $this->operator);
    }

    public function test_manual_reservation_release_cannot_dip_below_active_sales_allocations(): void
    {
        $this->stockPosting->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 50,
        ]);

        // Manual reservation of 10 M + Sales Allocation of 25 M => total reserved = 35 M
        $this->stockPosting->reserve([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 10,
            'reference' => 'MANUAL-HOLD',
        ]);

        $so = $this->orders->confirm($this->orders->create([
            'company_id' => $this->company->id,
            'customer_id' => $this->customer->id,
            'order_date' => '2026-12-08',
            'items' => [['product_id' => $this->fabric->id, 'unit_id' => $this->m->id, 'ordered_quantity' => 25]],
        ], $this->operator), $this->manager);

        $this->allocations->allocate($so->items[0], [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 25,
        ], $this->operator);

        $balance = StockBalance::query()
            ->forCompany($this->company->id)
            ->where('product_id', $this->fabric->id)
            ->where('godown_id', $this->main->id)
            ->where('location_id', $this->rackA1->id)
            ->firstOrFail();

        // Attempting to manually release 15 M (leaving 20 M < 25 M promised to SalesAllocation) must fail
        $this->actingAs($this->manager)
            ->post("/inventory/reservations/{$balance->id}/release", ['quantity' => 15])
            ->assertSessionHas('error');

        $this->assertSame(35.0, (float) $balance->fresh()->reserved);

        // Manually releasing the unpromised 10 M succeeds cleanly (leaving exactly 25 M)
        $this->actingAs($this->manager)
            ->post("/inventory/reservations/{$balance->id}/release", ['quantity' => 10])
            ->assertSessionHas('success');

        $this->assertSame(25.0, (float) $balance->fresh()->reserved);
        $this->stockPosting->assertInvariants();
    }
}
