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
 * Reservations screens (PLAN Phase 4 — the `reserve` / `unreserve` half of
 * the ledger).
 *
 * A reservation promises stock without moving it: available (on-hand −
 * reserved) shrinks, on-hand does not. Like every other write here it goes
 * through {@see StockPostingService} — never by editing a balance — so the
 * appended ledger row is what `violations()` later reconciles.
 *
 * READ (`inventory.view`) lists what is currently promised; WRITE
 * (`inventory.adjust`) reserves and releases, the same gate as a correction
 * because both decide what may be issued.
 */
class ReservationUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Godown $godown;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Promise Mills', 'code' => 'PRM']);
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
    private function receive(float $quantity): void
    {
        app(StockPostingService::class)->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => $quantity,
            'user_id' => auth()->id(),
        ]);
    }

    private function reserve(float $quantity, string $reference = 'SO-114'): void
    {
        app(StockPostingService::class)->reserve([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => $quantity,
            'reference' => $reference,
            'user_id' => auth()->id(),
        ]);
    }

    private function stock(): StockPostingService
    {
        return app(StockPostingService::class);
    }

    // -------------------------------------------------------------- reading

    public function test_empty_reservations_read_cleanly_and_guests_are_redirected(): void
    {
        $this->app['auth']->forgetGuards();
        $this->get('/inventory/reservations')->assertRedirect('/login');

        $this->actingAs($this->userWith('viewer'));
        $this->get('/inventory/reservations')
            ->assertOk()
            ->assertSee('No open reservations')
            ->assertSee('Promised');
    }

    public function test_a_reservation_shows_up_with_on_hand_reserved_and_available(): void
    {
        $this->receive(45.5);
        $this->reserve(12.5);

        $this->get('/inventory/reservations')
            ->assertOk()
            ->assertSee('Cotton Poplin')
            ->assertSee('GW1')
            ->assertSee('45.5')   // on-hand is untouched
            ->assertSee('12.5')   // reserved
            ->assertSee('33');    // available = 45.5 − 12.5

        // the balance row agrees, and on-hand never moved
        $balance = StockBalance::query()->firstOrFail();
        $this->assertEqualsWithDelta(45.5, $balance->quantity, 0.000001);
        $this->assertEqualsWithDelta(12.5, $balance->reserved, 0.000001);
        $this->assertEqualsWithDelta(33.0, $balance->available(), 0.000001);
    }

    public function test_reservations_are_never_leaked_across_companies(): void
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
        app(StockPostingService::class)->reserve([
            'company_id' => $other->id,
            'product_id' => $otherProduct->id,
            'godown_id' => $otherGodown->id,
            'quantity' => 40,
            'reference' => 'THEIR-SO',
        ]);

        $this->receive(10);
        $this->reserve(4);

        $this->get('/inventory/reservations')
            ->assertOk()
            ->assertSee('Cotton Poplin')
            ->assertDontSee('Their Oxford')
            ->assertDontSee('THEIR-SO');

        // the promised total counts OUR promise only
        $this->assertEqualsWithDelta(4.0, (float) StockBalance::query()
            ->where('company_id', $this->company->id)->sum('reserved'), 0.000001);
        $this->assertEqualsWithDelta(40.0, (float) StockBalance::query()
            ->where('company_id', $other->id)->sum('reserved'), 0.000001);
    }

    // -------------------------------------------------------------- writing

    public function test_a_reservation_is_posted_through_the_service_and_reconciles(): void
    {
        $this->receive(45.5);

        $this->post('/inventory/reservations', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 12.5,
            'reference' => 'SO-114',
            'note' => 'Held for the exporter',
        ])->assertRedirect('/inventory/reservations');

        // on-hand unchanged, reserved up, available down
        $balance = StockBalance::query()->firstOrFail();
        $this->assertEqualsWithDelta(45.5, $balance->quantity, 0.000001);
        $this->assertEqualsWithDelta(12.5, $balance->reserved, 0.000001);

        $movement = StockMovement::query()->where('movement_type', StockMovement::TYPE_RESERVE)->firstOrFail();
        $this->assertSame('SO-114', $movement->reference);
        $this->assertSame(auth()->id(), $movement->user_id);

        // the journal labels it, and the whole thing still reconciles
        $this->get('/inventory/movements')->assertOk()->assertSee('Reserve')->assertSee('SO-114');
        $this->stock()->assertInvariants();
    }

    public function test_the_reserve_form_is_refused_without_a_reference_or_with_a_bad_quantity(): void
    {
        $this->receive(10);
        $base = ['product_id' => $this->product->id, 'godown_id' => $this->godown->id];

        $this->from('/inventory/reservations/create')
            ->post('/inventory/reservations', $base + ['quantity' => 5, 'reference' => ''])
            ->assertRedirect('/inventory/reservations/create')
            ->assertSessionHasErrors('reference');

        $this->from('/inventory/reservations/create')
            ->post('/inventory/reservations', $base + ['quantity' => 0, 'reference' => 'SO-1'])
            ->assertRedirect('/inventory/reservations/create')
            ->assertSessionHasErrors('quantity');

        $this->from('/inventory/reservations/create')
            ->post('/inventory/reservations', $base + ['quantity' => -3, 'reference' => 'SO-1'])
            ->assertRedirect('/inventory/reservations/create')
            ->assertSessionHasErrors('quantity');

        $this->assertSame(1, StockMovement::count()); // only the receipt — nothing promised
        $this->assertEqualsWithDelta(0.0, StockBalance::query()->firstOrFail()->reserved, 0.000001);
    }

    public function test_a_reservation_cannot_promise_more_than_is_on_hand(): void
    {
        $this->receive(3);

        $response = $this->post('/inventory/reservations', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 5,
            'reference' => 'SO-999',
        ]);

        $response->assertSessionHas('error');
        $this->assertSame(1, StockMovement::count()); // only the receipt — nothing promised
        $this->assertEqualsWithDelta(0.0, StockBalance::query()->firstOrFail()->reserved, 0.000001);

        $this->stock()->assertInvariants();
    }

    public function test_addresses_and_products_must_belong_to_the_active_company(): void
    {
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $foreignGodown = Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Theirs']);

        $this->from('/inventory/reservations/create')
            ->post('/inventory/reservations', [
                'product_id' => $this->product->id,
                'godown_id' => $foreignGodown->id,
                'quantity' => 1,
                'reference' => 'Sneaky',
            ])
            ->assertRedirect('/inventory/reservations/create')
            ->assertSessionHasErrors('godown_id');

        $this->assertSame(0, StockMovement::count());
    }

    // ------------------------------------------------------------- release

    public function test_releasing_gives_the_promise_back_to_available(): void
    {
        $this->receive(45.5);
        $this->reserve(20);

        $balance = StockBalance::query()->firstOrFail();

        $this->post("/inventory/reservations/{$balance->id}/release", [
            'quantity' => 8,
            'note' => 'Order reduced',
        ])->assertRedirect('/inventory/reservations');

        $balance->refresh();
        $this->assertEqualsWithDelta(45.5, $balance->quantity, 0.000001); // still on-hand
        $this->assertEqualsWithDelta(12.0, $balance->reserved, 0.000001);
        $this->assertEqualsWithDelta(33.5, $balance->available(), 0.000001);

        $unreserve = StockMovement::query()->where('movement_type', StockMovement::TYPE_UNRESERVE)->firstOrFail();
        $this->assertEqualsWithDelta(-8.0, (float) $unreserve->quantity, 0.000001);

        $this->get('/inventory/movements')->assertOk()->assertSee('Unreserve');
        $this->stock()->assertInvariants();
    }

    public function test_releasing_more_than_is_reserved_is_refused(): void
    {
        $this->receive(45.5);
        $this->reserve(10);

        $balance = StockBalance::query()->firstOrFail();

        $this->post("/inventory/reservations/{$balance->id}/release", ['quantity' => 50])
            ->assertSessionHas('error');

        $balance->refresh();
        $this->assertEqualsWithDelta(10.0, $balance->reserved, 0.000001);
        $this->assertSame(0, StockMovement::query()->where('movement_type', StockMovement::TYPE_UNRESERVE)->count());

        $this->stock()->assertInvariants();
    }

    public function test_a_reservation_cannot_be_released_across_companies(): void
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
        app(StockPostingService::class)->reserve([
            'company_id' => $other->id,
            'product_id' => $otherProduct->id,
            'godown_id' => $otherGodown->id,
            'quantity' => 40,
            'reference' => 'THEIR-SO',
        ]);

        $foreign = StockBalance::query()->where('company_id', $other->id)->firstOrFail();

        $this->withSession(['current_company_id' => $this->company->id])
            ->post("/inventory/reservations/{$foreign->id}/release", ['quantity' => 5])
            ->assertForbidden();

        $foreign->refresh();
        $this->assertEqualsWithDelta(40.0, $foreign->reserved, 0.000001);
    }

    // --------------------------------------------------------------- roles

    public function test_only_adjust_holders_may_reserve_or_release(): void
    {
        $this->receive(10);

        $this->actingAs($this->userWith('operator'));
        $this->get('/inventory/reservations')->assertOk();          // inventory.view ✓
        $this->get('/inventory/reservations/create')->assertForbidden();
        $this->post('/inventory/reservations', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 1,
            'reference' => 'nope',
        ])->assertForbidden();

        $balance = StockBalance::query()->firstOrFail();
        $this->post("/inventory/reservations/{$balance->id}/release", ['quantity' => 1])->assertForbidden();

        $this->actingAs($this->userWith('manager'));
        $this->get('/inventory/reservations/create')->assertOk();
        $this->post('/inventory/reservations', [
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 2,
            'reference' => 'SO-2',
        ])->assertRedirect('/inventory/reservations');

        $this->assertEqualsWithDelta(2.0, $this->stock()->reserved($this->company->id, $this->product->id), 0.000001);
    }

    public function test_the_reserve_form_renders_products_and_addresses(): void
    {
        $this->get('/inventory/reservations/create')
            ->assertOk()
            ->assertSee('Reserve stock')
            ->assertSee('Cotton Poplin')
            ->assertSee('GW1')
            ->assertSee('Reference');
    }

    public function test_the_release_button_asks_through_data_confirm_on_its_form(): void
    {
        $this->receive(45.5);
        $this->reserve(20);

        $response = $this->get('/inventory/reservations');

        $response->assertOk();
        // The question lives on the <form>, not as an inline handler on the
        // button: app.js intercepts submit and shows a SweetAlert2 confirm.
        $response->assertSee('data-confirm="Release this reservation back to available stock?"', false);
        $response->assertDontSee('onclick="return confirm(', false);
        $response->assertDontSee('onsubmit="return confirm(', false);
    }

    public function test_the_sidebar_links_the_live_reservation_screens(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('href="'.route('inventory.reservations.index').'"', false);
        $response->assertSee('Reservations');
        // it is a real link now, never a disabled roadmap placeholder
        $this->assertStringNotContainsString(
            '<span class="nav-item is-disabled" title="Planned for Phase 4">',
            (string) $response->getContent(),
        );
    }
}
