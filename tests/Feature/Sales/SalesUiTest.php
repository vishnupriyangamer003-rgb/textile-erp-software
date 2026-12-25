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

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Dispatch;
use App\Models\Godown;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\ProductVariant;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesProductionRequirement;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sales order / allocation / requirement / dispatch screens (Phase 8.2).
 *
 * The HTTP layer is a shell over the sales services, so these tests prove the
 * wiring (routes, gates, validation, flash handling) and that the availability
 * preview reports `on_hand − reserved` without writing anything.
 */
class SalesUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Branch $branch;

    private Customer $customer;

    private Product $fabric;

    private ProductVariant $fabricBlue;

    private Godown $main;

    private Location $rackA1;

    private Unit $kg;

    private Unit $bale;

    /** @var array<string, mixed> */
    private array $soPayload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Alpha Textiles', 'code' => 'ALP']);
        $this->branch = Branch::create(['company_id' => $this->company->id, 'name' => 'Main Unit', 'code' => 'MU1']);
        $this->customer = Customer::create(['company_id' => $this->company->id, 'code' => 'CUS-1', 'name' => 'Matrix Knits']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->fabric = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);
        $this->fabricBlue = ProductVariant::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'sku' => 'POP1-BLUE',
            'name' => 'Poplin Blue',
            'combination' => [],
            'combo_hash' => sha1('pop1-blue'),
        ]);

        $this->main = Godown::create(['company_id' => $this->company->id, 'code' => 'MAIN', 'name' => 'Main Store']);
        $this->rackA1 = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->main->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        StockBalance::create([
            'company_id' => $this->company->id,
            'product_id' => $this->fabric->id,
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 100,
            'reserved' => 0,
        ]);

        $this->kg = Unit::where('code', 'KG')->firstOrFail();
        $this->bale = Unit::where('code', 'BALE')->firstOrFail();

        $this->soPayload = [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'order_date' => '2026-12-06',
            'requested_delivery_date' => '2026-12-15',
            'customer_po_no' => 'CPO-77',
            'items' => [[
                'product_id' => $this->fabric->id,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 10,
                'instructions' => 'Rolled, not folded',
            ]],
        ];
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $this->company->id])->save();
        $user->assignRole($role);

        return $user;
    }

    /** Create + confirm an order through the services the screens call. */
    private function confirmedOrder(float $quantity = 10): SalesOrder
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/sales/orders', array_merge($this->soPayload, [
            'items' => [array_merge($this->soPayload['items'][0], ['ordered_quantity' => $quantity])],
        ]))->assertRedirect();

        $so = SalesOrder::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->post("/sales/orders/{$so->id}/confirm")->assertRedirect();

        return $so->fresh();
    }

    public function test_guest_redirect_viewer_readonly_and_sidebar_live_link(): void
    {
        $this->get('/sales/orders')->assertRedirect('/login');
        $this->get('/sales/orders/create')->assertRedirect('/login');
        $this->get('/sales/dispatches')->assertRedirect('/login');

        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('href="'.route('sales.orders.index').'"', false);

        $this->actingAs($viewer)->get('/sales/orders')->assertOk();
        $this->actingAs($viewer)->get('/sales/orders/create')->assertForbidden();
        $this->actingAs($viewer)->post('/sales/orders', $this->soPayload)->assertForbidden();
        $this->actingAs($viewer)->get('/sales/dispatches/create')->assertForbidden();
    }

    public function test_operator_creates_and_edits_a_draft_and_manager_confirms_it(): void
    {
        $operator = $this->userWithRole('operator');
        $manager = $this->userWithRole('manager');

        $this->actingAs($operator)->get('/sales/orders/create')
            ->assertOk()
            ->assertSee('Order header')
            ->assertSee('Check stock');

        $this->actingAs($operator)->post('/sales/orders', $this->soPayload)->assertRedirect();

        $so = SalesOrder::where('so_number', 'SO-000001')->firstOrFail();
        $this->assertSame(SalesOrder::STATUS_DRAFT, $so->status);
        $this->assertCount(1, $so->items);
        $this->assertSame(10.0, (float) $so->items->first()->stock_quantity);

        $this->actingAs($operator)->get('/sales/orders?q=SO-000001')
            ->assertOk()
            ->assertSee('SO-000001')
            ->assertSee('Matrix Knits');

        // The show screen renders the live availability preview per line.
        $this->actingAs($operator)->get("/sales/orders/{$so->id}")
            ->assertOk()
            ->assertSee('Stock availability')
            ->assertSee('available');

        // JSON preview: available = on hand − reserved, and nothing is reserved.
        $this->actingAs($operator)
            ->getJson('/sales/availability?product_id='.$this->fabric->id)
            ->assertOk()
            ->assertJson([
                'on_hand' => 100.0,
                'reserved' => 0.0,
                'available' => 100.0,
            ])
            ->assertJsonPath('addresses.0.godown_code', 'MAIN');

        // The preview writes nothing.
        $this->assertSame(0.0, (float) StockBalance::firstOrFail()->reserved);

        $this->actingAs($operator)->get("/sales/orders/{$so->id}/edit")->assertOk();

        $this->actingAs($operator)->put("/sales/orders/{$so->id}", array_merge($this->soPayload, [
            'customer_po_no' => 'CPO-78',
            'items' => [array_merge($this->soPayload['items'][0], ['ordered_quantity' => 12])],
        ]))->assertRedirect("/sales/orders/{$so->id}");

        $so->refresh();
        $this->assertSame('CPO-78', $so->customer_po_no);
        $this->assertSame(12.0, (float) $so->items()->first()->stock_quantity);

        // Confirm is the approve gate: operator lacks it.
        $this->actingAs($operator)->post("/sales/orders/{$so->id}/confirm")->assertForbidden();

        $this->actingAs($manager)->post("/sales/orders/{$so->id}/confirm")
            ->assertRedirect("/sales/orders/{$so->id}")
            ->assertSessionHas('success');
        $this->assertSame(SalesOrder::STATUS_CONFIRMED, $so->fresh()->status);

        // A confirmed order is no longer editable through the screen.
        $this->actingAs($operator)->get("/sales/orders/{$so->id}/edit")
            ->assertRedirect("/sales/orders/{$so->id}")
            ->assertSessionHas('error');
    }

    public function test_allocation_release_and_production_requirement_screens(): void
    {
        $admin = $this->userWithRole('admin');
        $so = $this->confirmedOrder(10);
        $item = $so->items()->firstOrFail();

        $this->actingAs($admin)->get("/sales/orders/{$so->id}/allocations")
            ->assertOk()
            ->assertSee('Reserve more stock');

        $this->actingAs($admin)->post("/sales/orders/{$so->id}/items/{$item->id}/allocations", [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'unit_id' => $this->kg->id,
            'quantity' => 6,
        ])->assertRedirect("/sales/orders/{$so->id}")->assertSessionHas('success');

        $allocation = SalesAllocation::query()->firstOrFail();
        $this->assertSame(6.0, $allocation->remainingQuantity());
        $this->assertSame(6.0, (float) StockBalance::firstOrFail()->reserved);

        $this->actingAs($admin)
            ->getJson('/sales/availability?product_id='.$this->fabric->id)
            ->assertOk()
            ->assertJson(['available' => 94.0, 'reserved' => 6.0]);

        // Over-allocation is refused with a flash error, never a 500.
        $this->actingAs($admin)
            ->from("/sales/orders/{$so->id}/allocations")
            ->post("/sales/orders/{$so->id}/items/{$item->id}/allocations", [
                'godown_id' => $this->main->id,
                'quantity' => 5,
            ])
            ->assertRedirect("/sales/orders/{$so->id}/allocations")
            ->assertSessionHas('error');

        $this->actingAs($admin)->post("/sales/allocations/{$allocation->id}/release", [
            'quantity' => 2,
        ])->assertRedirect("/sales/orders/{$so->id}")->assertSessionHas('success');

        $this->assertSame(4.0, $allocation->fresh()->remainingQuantity());
        $this->assertSame(4.0, (float) StockBalance::firstOrFail()->reserved);

        $this->actingAs($admin)->get("/sales/orders/{$so->id}/requirements")
            ->assertOk()
            ->assertSee('Record a production requirement');

        $this->actingAs($admin)->post("/sales/orders/{$so->id}/items/{$item->id}/requirements", [
            'shortfall_quantity' => 3,
            'notes' => 'Weave 3 extra kg',
        ])->assertRedirect("/sales/orders/{$so->id}")->assertSessionHas('success');

        $requirement = SalesProductionRequirement::query()->firstOrFail();
        $this->assertSame(3.0, (float) $requirement->shortfall_quantity);
        $this->assertSame(SalesProductionRequirement::STATUS_PENDING, $requirement->status);

        $this->actingAs($admin)->post("/sales/requirements/{$requirement->id}/cancel")
            ->assertRedirect("/sales/orders/{$so->id}")->assertSessionHas('success');
        $this->assertSame(SalesProductionRequirement::STATUS_CANCELLED, $requirement->fresh()->status);

        // Unsatisfiable shortfall beyond the open unallocated quantity is refused.
        $this->actingAs($admin)
            ->post("/sales/orders/{$so->id}/items/{$item->id}/requirements", ['shortfall_quantity' => 9])
            ->assertSessionHas('error');
    }

    public function test_dispatch_screen_drafts_and_posts_against_the_order(): void
    {
        $admin = $this->userWithRole('admin');
        $so = $this->confirmedOrder(10);
        $item = $so->items()->firstOrFail();

        $this->actingAs($admin)->post("/sales/orders/{$so->id}/items/{$item->id}/allocations", [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 10,
        ])->assertSessionHas('success');

        $allocation = SalesAllocation::query()->firstOrFail();

        $this->actingAs($admin)->get('/sales/dispatches/create?sales_order_id='.$so->id)
            ->assertOk()
            ->assertSee('Dispatch lines');

        $this->actingAs($admin)->post('/sales/dispatches', [
            'sales_order_id' => $so->id,
            'dispatch_date' => '2026-12-06',
            'delivery_reference' => 'LR-1',
            'items' => [[
                'sales_order_item_id' => $item->id,
                'unit_id' => $this->kg->id,
                'dispatched_quantity' => 10,
                'godown_id' => $this->main->id,
                'location_id' => $this->rackA1->id,
                'sales_allocation_id' => $allocation->id,
            ]],
        ])->assertRedirect();

        $dispatch = Dispatch::where('dispatch_number', 'DSP-000001')->firstOrFail();
        $this->assertSame(Dispatch::STATUS_DRAFT, $dispatch->status);
        $this->assertCount(1, $dispatch->items);

        // A draft dispatch has moved nothing yet.
        $this->assertSame(100.0, (float) StockBalance::firstOrFail()->quantity);
        $this->assertSame(SalesOrder::STATUS_CONFIRMED, $so->fresh()->status);

        $this->actingAs($admin)->get("/sales/dispatches/{$dispatch->id}")
            ->assertOk()
            ->assertSee('DSP-000001')
            ->assertSee('Post dispatch');

        $this->actingAs($admin)->post("/sales/dispatches/{$dispatch->id}/post")
            ->assertRedirect("/sales/dispatches/{$dispatch->id}")
            ->assertSessionHas('success');

        $balance = StockBalance::firstOrFail();
        $this->assertSame(90.0, (float) $balance->quantity);
        $this->assertSame(0.0, (float) $balance->reserved);

        $this->assertSame(Dispatch::STATUS_POSTED, $dispatch->fresh()->status);
        $this->assertSame(SalesAllocation::STATUS_DISPATCHED, $allocation->fresh()->status);
        $this->assertSame(SalesOrder::STATUS_DISPATCHED, $so->fresh()->status);
        $this->assertSame(10.0, (float) $item->fresh()->dispatched_stock_quantity);

        // Posted dispatches are immutable.
        $this->actingAs($admin)->delete("/sales/dispatches/{$dispatch->id}")
            ->assertRedirect("/sales/dispatches/{$dispatch->id}")
            ->assertSessionHas('error');
    }

    public function test_cross_company_isolation_validation_and_delete_guards(): void
    {
        $admin = $this->userWithRole('admin');
        $operator = $this->userWithRole('operator');

        $other = Company::create(['name' => 'Beta Mills', 'code' => 'BTM']);
        $otherCustomer = Customer::create(['company_id' => $other->id, 'code' => 'CUS-B', 'name' => 'Beta Knits']);

        $foreign = SalesOrder::create([
            'company_id' => $other->id,
            'so_number' => 'SO-FOREIGN',
            'customer_id' => $otherCustomer->id,
            'order_date' => '2026-12-06',
            'status' => SalesOrder::STATUS_DRAFT,
        ]);

        $this->actingAs($admin)->get("/sales/orders/{$foreign->id}")->assertForbidden();
        $this->actingAs($admin)->get("/sales/orders/{$foreign->id}/edit")->assertForbidden();
        $this->actingAs($admin)->get("/sales/orders/{$foreign->id}/allocations")->assertForbidden();
        $this->actingAs($admin)->get("/sales/orders/{$foreign->id}/requirements")->assertForbidden();
        $this->actingAs($admin)->put("/sales/orders/{$foreign->id}", $this->soPayload)->assertForbidden();
        $this->actingAs($admin)->post("/sales/orders/{$foreign->id}/confirm")->assertForbidden();
        $this->actingAs($admin)->delete("/sales/orders/{$foreign->id}")->assertForbidden();

        // Variant that belongs to another product is rejected by validation.
        $this->actingAs($admin)->post('/sales/orders', array_merge($this->soPayload, [
            'items' => [[
                'product_id' => $this->fabric->id,
                'product_variant_id' => 999999,
                'unit_id' => $this->kg->id,
                'ordered_quantity' => 5,
            ]],
        ]))->assertSessionHasErrors('items.0.product_variant_id');

        // An unconfigured packaging unit is an operator-fixable flash error.
        $this->actingAs($admin)
            ->from('/sales/orders/create')
            ->post('/sales/orders', array_merge($this->soPayload, [
                'items' => [[
                    'product_id' => $this->fabric->id,
                    'unit_id' => $this->bale->id,
                    'ordered_quantity' => 1,
                ]],
            ]))
            ->assertRedirect('/sales/orders/create')
            ->assertSessionHas('error');

        // Draft delete: operator lacks the delete ability, admin succeeds.
        $this->actingAs($admin)->post('/sales/orders', $this->soPayload)->assertRedirect();
        $draft = SalesOrder::query()->latest('id')->firstOrFail();

        $this->actingAs($operator)->delete("/sales/orders/{$draft->id}")->assertForbidden();
        $this->actingAs($admin)->delete("/sales/orders/{$draft->id}")
            ->assertRedirect('/sales/orders')
            ->assertSessionHas('success');
        $this->assertSoftDeleted($draft);

        // Cancel is blocked while an allocation still holds a reservation.
        $locked = $this->confirmedOrder(5);
        $line = $locked->items()->firstOrFail();

        $this->actingAs($admin)->post("/sales/orders/{$locked->id}/items/{$line->id}/allocations", [
            'godown_id' => $this->main->id,
            'location_id' => $this->rackA1->id,
            'quantity' => 5,
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post("/sales/orders/{$locked->id}/cancel")
            ->assertRedirect("/sales/orders/{$locked->id}")
            ->assertSessionHas('error');
        $this->assertSame(SalesOrder::STATUS_CONFIRMED, $locked->fresh()->status);
    }
}
