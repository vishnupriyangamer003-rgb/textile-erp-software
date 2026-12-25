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

namespace Tests\Feature\Inventory;

use App\Models\Company;
use App\Models\Godown;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Stock enquiry + correction screens (PLAN Phase 4 task 4.3): balances and the
 * append-only journal are readable with `inventory.view`, and every change
 * goes through StockPostingService as a signed correction with a reason —
 * never by editing a balance row.
 */
class StockUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Godown $godown;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Ledger Mills', 'code' => 'LDM']);
        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);
        $this->godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);

        $this->actingAs($this->userWith('admin'));
    }

    private function userWith(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /** Receive stock the normal way (single posting service call). */
    private function receive(float $quantity): StockMovement
    {
        return app(StockPostingService::class)->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => $quantity,
            'user_id' => auth()->id(),
        ]);
    }

    // --------------------------------------------------------- enquiry read

    public function test_empty_ledger_reads_cleanly_and_guests_are_redirected(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get('/inventory/stock')->assertRedirect('/login');

        $this->actingAs($this->userWith('viewer'));
        $this->get('/inventory/stock')->assertOk()->assertSee('No stock balances yet');
        $this->get('/inventory/movements')->assertOk()->assertSee('The journal is empty');
    }

    public function test_a_receipt_shows_up_in_balances_and_journal(): void
    {
        $this->receive(45.5);

        $this->get('/inventory/stock')
            ->assertOk()
            ->assertSee('Cotton Poplin')
            ->assertSee('GW1')
            ->assertSee('45.5');

        $this->get('/inventory/movements')
            ->assertOk()
            ->assertSee('Inward')
            ->assertSee('+45.5')
            ->assertSee('45.5');
    }

    public function test_the_journal_filters_by_movement_type(): void
    {
        $this->receive(10);
        $this->post('/inventory/adjustments', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => -2,
            'reason' => 'Damaged piece found',
        ]);

        $this->get('/inventory/movements?type=outward')->assertOk()->assertSee('The journal is empty');
        $this->get('/inventory/movements?type=correction')->assertOk()->assertSee('Damaged piece found');
    }

    public function test_stock_is_never_leaked_across_companies(): void
    {
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $otherGodown = Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Theirs']);
        $otherType = ProductType::create(['company_id' => $other->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $otherProduct = Product::create([
            'company_id' => $other->id,
            'product_type_id' => $otherType->id,
            'code' => 'OXF9',
            'name' => 'Their Oxford',
        ]);

        app(StockPostingService::class)->receive([
            'company_id' => $other->id,
            'product_id' => $otherProduct->id,
            'godown_id' => $otherGodown->id,
            'quantity' => 99,
        ]);

        $this->receive(1);

        $this->get('/inventory/stock')
            ->assertOk()
            ->assertSee('Cotton Poplin')
            ->assertDontSee('Their Oxford');

        $this->get('/inventory/movements')
            ->assertOk()
            ->assertDontSee('Their Oxford');
    }

    // ---------------------------------------------------------- adjustments

    public function test_a_correction_is_posted_with_a_reason_and_reconciles(): void
    {
        $this->receive(10);

        $this->post('/inventory/adjustments', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => -1.5,
            'reason' => 'Damaged piece found in roll',
            'note' => 'Monthly count',
        ])->assertRedirect('/inventory/stock');

        $this->assertEqualsWithDelta(8.5, StockBalance::query()->firstOrFail()->quantity, 0.000001);

        $correction = StockMovement::query()->where('movement_type', StockMovement::TYPE_CORRECTION)->firstOrFail();
        $this->assertSame('Damaged piece found in roll', $correction->reason);
        $this->assertSame(auth()->id(), $correction->user_id);

        $this->get('/inventory/movements')->assertOk()->assertSee('Damaged piece found in roll');
    }

    public function test_the_adjustment_form_is_refused_without_a_reason_or_with_zero(): void
    {
        $base = ['product_id' => $this->product->id, 'godown_id' => $this->godown->id];

        $this->from('/inventory/adjustments/create')
            ->post('/inventory/adjustments', $base + ['quantity' => -1, 'reason' => ''])
            ->assertRedirect('/inventory/adjustments/create')
            ->assertSessionHasErrors('reason');

        $this->from('/inventory/adjustments/create')
            ->post('/inventory/adjustments', $base + ['quantity' => 0, 'reason' => 'counted'])
            ->assertRedirect('/inventory/adjustments/create')
            ->assertSessionHasErrors('quantity');

        $this->assertSame(0, StockMovement::count());
    }

    public function test_a_correction_cannot_push_stock_below_zero(): void
    {
        $this->receive(3);

        $response = $this->post('/inventory/adjustments', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => -5,
            'reason' => 'Miscounted earlier',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(1, StockMovement::count()); // only the receipt — nothing posted
        $this->assertEqualsWithDelta(3.0, StockBalance::query()->firstOrFail()->quantity, 0.000001);
    }

    public function test_addresses_and_products_must_belong_to_the_active_company(): void
    {
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $foreignGodown = Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Theirs']);

        $this->from('/inventory/adjustments/create')
            ->post('/inventory/adjustments', [
                'product_id' => $this->product->id,
                'godown_id' => $foreignGodown->id,
                'quantity' => 1,
                'reason' => 'Sneaky',
            ])
            ->assertRedirect('/inventory/adjustments/create')
            ->assertSessionHasErrors('godown_id');

        $this->assertSame(0, StockMovement::count());
    }

    // --------------------------------------------------------------- roles

    public function test_only_adjust_holders_may_post_corrections(): void
    {
        $this->actingAs($this->userWith('operator'));
        $this->get('/inventory/adjustments/create')->assertForbidden();
        $this->post('/inventory/adjustments', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 1,
            'reason' => 'nope',
        ])->assertForbidden();

        $this->actingAs($this->userWith('manager'));
        $this->get('/inventory/adjustments/create')->assertOk();
    }

    public function test_the_sidebar_links_the_live_stock_screens(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('href="'.route('inventory.stock.index').'"', false);
        $response->assertSee('href="'.route('inventory.adjustments.create').'"', false);
        $response->assertSee('Stock enquiry');
    }

    // ------------------------------------------------------------- dashboard

    public function test_the_dashboard_on_hand_kpi_reads_the_derived_balance(): void
    {
        // A company exists but no stock has been posted yet: the tile reads 0
        // from the (empty) derived balances rather than a stale placeholder.
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('0 address(es)')
            ->assertDontSee('Create a company to start the ledger');

        $this->receive(45.5);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('45.5')      // on-hand total
            ->assertSee('1 address(es)');
    }

    public function test_the_dashboard_kpi_counts_reserved_separately_from_on_hand(): void
    {
        $this->receive(45.5);
        app(StockPostingService::class)->reserve([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 12.5,
            'reference' => 'SO-114',
        ]);

        // On-hand stays 45.5 while the hint reports the 12.5 that is promised.
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('45.5')
            ->assertSee('12.5 reserved');
    }
}
