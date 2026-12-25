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
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Inventory\InventoryException;
use App\Support\Inventory\StockPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * StockPostingService contract (PLAN Phase 4 — "single posting service"):
 * one transaction writes the ledger row AND the balance row, nothing ever
 * goes negative (on-hand and available), a transfer is two linked rows,
 * posted rows are immutable, and balance ≡ Σ(ledger) always holds.
 */
class StockPostingServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private Godown $godown;

    private StockPostingService $service;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->userId = User::factory()->create()->id;
        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AAA']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);
        $this->service = app(StockPostingService::class);
    }

    // ---------------------------------------------------------- atomicity

    public function test_receiving_writes_the_ledger_row_and_the_balance_together(): void
    {
        $movement = $this->receive(45.5);

        $this->assertSame(StockMovement::TYPE_INWARD, $movement->movement_type);
        $this->assertEqualsWithDelta(0.0, $movement->balance_before, 0.000001);
        $this->assertEqualsWithDelta(45.5, $movement->balance_after, 0.000001);

        $balance = StockBalance::query()->firstOrFail();
        $this->assertEqualsWithDelta(45.5, $balance->quantity, 0.000001);
        $this->assertEqualsWithDelta(45.5, $this->service->onHand($this->company->id, $this->product->id), 0.000001);

        $this->assertSame([], $this->service->violations());
        $this->service->assertInvariants();
    }

    public function test_a_failure_mid_post_rolls_back_ledger_and_balance_alike(): void
    {
        $this->receive(45.5);

        // Blow up right after the ledger row exists but before the balance
        // row is touched — the whole transaction must unwind.
        StockMovement::created(static function (): void {
            throw new \RuntimeException('forced failure after the ledger row');
        });

        try {
            $this->service->receive([
                'company_id' => $this->company->id,
                'product_id' => $this->product->id,
                'godown_id' => $this->godown->id,
                'quantity' => 5,
                'user_id' => $this->userId,
            ]);
            $this->fail('the forced exception should have propagated');
        } catch (\RuntimeException $exception) {
            $this->assertSame('forced failure after the ledger row', $exception->getMessage());
        }

        // Exactly the first movement survived; nothing from the failed post.
        $this->assertSame(1, StockMovement::count());
        $this->assertEqualsWithDelta(45.5, StockBalance::query()->firstOrFail()->quantity, 0.000001);
        $this->service->assertInvariants();
    }

    // ------------------------------------------------------- never negative

    public function test_issuing_more_than_on_hand_is_refused_and_writes_nothing(): void
    {
        $this->receive(10);

        try {
            $this->service->issue([
                'company_id' => $this->company->id,
                'product_id' => $this->product->id,
                'godown_id' => $this->godown->id,
                'quantity' => 10.5,
                'user_id' => $this->userId,
            ]);
            $this->fail('over-issuing must be refused');
        } catch (InventoryException $exception) {
            $this->assertStringContainsString('Refused outward of 10.5', $exception->getMessage());
        }

        $this->assertSame(1, StockMovement::count()); // only the receipt
        $this->assertEqualsWithDelta(10.0, StockBalance::query()->firstOrFail()->quantity, 0.000001);
    }

    public function test_a_double_issue_cannot_oversell(): void
    {
        $this->receive(10);

        // Two workers race for the same stock: the first wins, the second —
        // even though it saw 10 available a moment earlier — is refused.
        $this->service->issue([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 6,
        ]);

        try {
            $this->service->issue([
                'company_id' => $this->company->id,
                'product_id' => $this->product->id,
                'godown_id' => $this->godown->id,
                'quantity' => 6,
            ]);
            $this->fail('the second issue must be refused');
        } catch (InventoryException) {
            // expected: only 4 remained
        }

        $this->assertEqualsWithDelta(4.0, $this->service->onHand($this->company->id, $this->product->id), 0.000001);
        $this->service->assertInvariants();
    }

    public function test_reserved_stock_cannot_be_issued(): void
    {
        $this->receive(10);
        $this->service->reserve([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 8,
        ]);

        // On-hand is still 10 but only 2 may leave the godown.
        $this->assertEqualsWithDelta(10.0, $this->service->onHand($this->company->id, $this->product->id), 0.000001);
        $this->assertEqualsWithDelta(2.0, $this->service->available($this->company->id, $this->product->id), 0.000001);

        $this->expectException(InventoryException::class);
        $this->service->issue([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 5,
        ]);
    }

    public function test_releasing_a_reservation_gives_the_quantity_back(): void
    {
        $this->receive(10);
        $this->service->reserve([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 8,
        ]);
        $this->service->release([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 8,
        ]);

        $this->assertEqualsWithDelta(10.0, $this->service->available($this->company->id, $this->product->id), 0.000001);
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovement::TYPE_RESERVE)->count());
        $this->assertSame(1, StockMovement::query()->where('movement_type', StockMovement::TYPE_UNRESERVE)->count());
        $this->assertEqualsWithDelta(0.0, StockBalance::query()->firstOrFail()->reserved, 0.000001);
        $this->service->assertInvariants();
    }

    // ----------------------------------------------------------- transfer

    public function test_a_transfer_writes_two_linked_rows_and_reconciles_both_sides(): void
    {
        $second = Godown::create(['company_id' => $this->company->id, 'code' => 'GW2', 'name' => 'Dyeing Store']);
        $this->receive(30);

        [$out, $in] = $this->service->transfer([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'from_godown_id' => $this->godown->id,
            'to_godown_id' => $second->id,
            'quantity' => 12,
            'reference' => 'TRF-01',
            'user_id' => $this->userId,
        ]);

        $this->assertSame(StockMovement::TYPE_TRANSFER, $out->movement_type);
        $this->assertSame(StockMovement::TYPE_TRANSFER, $in->movement_type);
        $this->assertEqualsWithDelta(-12.0, $out->quantity, 0.000001);
        $this->assertEqualsWithDelta(12.0, $in->quantity, 0.000001);
        $this->assertSame($out->id, $in->related_movement_id);

        // Both sides have their own balance, both reconcile with their ledger.
        $this->assertEqualsWithDelta(18.0, $this->service->onHand($this->company->id, $this->product->id, null, $this->godown->id), 0.000001);
        $this->assertEqualsWithDelta(12.0, $this->service->onHand($this->company->id, $this->product->id, null, $second->id), 0.000001);
        $this->assertEqualsWithDelta(30.0, $this->service->onHand($this->company->id, $this->product->id), 0.000001);
        $this->service->assertInvariants();
    }

    public function test_a_transfer_cannot_send_more_than_the_source_holds(): void
    {
        $second = Godown::create(['company_id' => $this->company->id, 'code' => 'GW2', 'name' => 'Dyeing Store']);
        $this->receive(5);

        try {
            $this->service->transfer([
                'company_id' => $this->company->id,
                'product_id' => $this->product->id,
                'from_godown_id' => $this->godown->id,
                'to_godown_id' => $second->id,
                'quantity' => 9,
            ]);
            $this->fail('an over-transfer must be refused');
        } catch (InventoryException $exception) {
            $this->assertStringContainsString('Cannot transfer', $exception->getMessage());
        }

        $this->assertSame(1, StockMovement::count()); // only the receipt — the failed transfer wrote nothing
        $this->service->assertInvariants();
    }

    // ----------------------------------------------------------- immutability

    public function test_posted_ledger_rows_are_immutable(): void
    {
        $movement = $this->receive(45.5);

        try {
            $movement->forceFill(['quantity' => 999])->save();
            $this->fail('updating a ledger row must throw');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            $movement->delete();
            $this->fail('deleting a ledger row must throw');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertEqualsWithDelta(45.5, StockMovement::query()->firstOrFail()->quantity, 0.000001);
    }

    // --------------------------------------------------------- corrections

    public function test_a_correction_needs_a_reason_and_may_not_zero_out(): void
    {
        $base = [
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'movement_type' => StockMovement::TYPE_CORRECTION,
        ];

        try {
            $this->service->post(array_merge($base, ['quantity' => -1]));
            $this->fail('a correction without a reason must be refused');
        } catch (InventoryException $exception) {
            $this->assertStringContainsString('reason', $exception->getMessage());
        }

        try {
            $this->service->post(array_merge($base, ['quantity' => 0, 'reason' => 'counted']));
            $this->fail('a zero correction must be refused');
        } catch (InventoryException $exception) {
            $this->assertStringContainsString('change the quantity', $exception->getMessage());
        }

        $this->receive(10);
        $this->service->post(array_merge($base, ['quantity' => -1.5, 'reason' => 'Damaged piece found in roll']));

        $this->assertEqualsWithDelta(8.5, $this->service->onHand($this->company->id, $this->product->id), 0.000001);
        $this->service->assertInvariants();
    }

    // -------------------------------------------------------- invariants

    public function test_a_hand_edited_balance_is_caught_by_the_invariant_check(): void
    {
        $this->receive(45.5);

        // Simulate a rogue write outside the posting service.
        StockBalance::query()->firstOrFail()->forceFill(['quantity' => 999])->save();

        $violations = $this->service->violations();
        $this->assertCount(1, $violations);
        $this->assertStringContainsString('quantity 999', $violations[0]);

        $this->expectException(InventoryException::class);
        $this->service->assertInvariants();
    }

    // -------------------------------------------------------- scoping & guards

    public function test_addresses_and_products_must_belong_to_the_movement_company(): void
    {
        $other = Company::create(['name' => 'Beta Textiles', 'code' => 'BBB']);
        $foreignGodown = Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Their Store']);
        $type = ProductType::create(['company_id' => $other->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $foreignProduct = Product::create([
            'company_id' => $other->id,
            'product_type_id' => $type->id,
            'code' => 'OXF9',
            'name' => 'Their Oxford',
        ]);

        $this->expectException(InventoryException::class);
        $this->service->receive([
            'company_id' => $this->company->id,
            'product_id' => $foreignProduct->id,
            'godown_id' => $this->godown->id,
            'quantity' => 1,
        ]);
    }

    public function test_an_unknown_address_is_refused_before_anything_is_written(): void
    {
        try {
            $this->service->receive([
                'company_id' => $this->company->id,
                'product_id' => $this->product->id,
                'godown_id' => 4242,
                'quantity' => 1,
            ]);
            $this->fail('an unknown godown must be refused');
        } catch (InventoryException $exception) {
            $this->assertStringContainsString('godown', $exception->getMessage());
        }

        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, StockBalance::count());
    }

    public function test_transfers_must_go_through_transfer_not_post(): void
    {
        $this->expectException(InventoryException::class);
        $this->service->post([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'movement_type' => StockMovement::TYPE_TRANSFER,
            'quantity' => 1,
        ]);
    }

    public function test_locations_are_optional_but_must_belong_to_the_company(): void
    {
        $location = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->godown->id,
            'code' => 'A-01',
            'name' => 'Rack A1',
        ]);

        $movement = $this->receive(10, ['location_id' => $location->id]);
        $this->assertSame($location->id, $movement->location_id);
        $this->assertEqualsWithDelta(
            10.0,
            $this->service->onHand($this->company->id, $this->product->id, null, $this->godown->id, $location->id),
            0.000001,
        );

        $other = Company::create(['name' => 'Beta Textiles', 'code' => 'BBB']);
        $foreignLocation = Location::create([
            'company_id' => $other->id,
            'godown_id' => $this->godown->id,
            'code' => 'Z-09',
            'name' => 'Their Rack',
        ]);

        $this->expectException(InventoryException::class);
        $this->service->receive([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'location_id' => $foreignLocation->id,
            'quantity' => 1,
        ]);
    }

    // -------------------------------------------------------------- helpers

    private function receive(float $quantity, array $overrides = []): StockMovement
    {
        return $this->service->receive(array_merge([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => $quantity,
            'user_id' => $this->userId,
        ], $overrides));
    }
}
