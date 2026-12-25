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
use App\Models\InventoryPackage;
use App\Models\Location;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Support\Inventory\StockPostingService;
use App\Support\Units\PackageService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Package → address transfer wiring (PLAN Phase 4 task 4.3): ONE transaction
 * writes the package journal entry AND the stock ledger rows, so the address
 * on the package can never disagree with where the ledger says the stock sits.
 */
class PackageTransferTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private Godown $godown;

    private Godown $target;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitCatalogueSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->user = User::factory()->create();
        $this->user->assignRole('admin');
        $this->actingAs($this->user);

        $this->company = Company::create(['name' => 'Ledger Mills', 'code' => 'LDM']);
        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);
        $this->target = Godown::create(['company_id' => $this->company->id, 'code' => 'GW2', 'name' => 'Dyeing Store']);
    }

    private function makePackage(float $quantity = 45.5): InventoryPackage
    {
        return app(PackageService::class)->create([
            'company_id' => $this->company->id,
            'package_code' => 'R-'.uniqid(),
            'package_type_id' => Unit::where('code', 'ROLL')->firstOrFail()->id,
            'product_id' => $this->product->id,
            'stock_unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => $quantity,
        ], $this->user->id);
    }

    // ------------------------------------------------------- first addressing

    public function test_the_first_transfer_posts_the_package_stock_into_the_ledger(): void
    {
        $package = $this->makePackage(45.5);

        $this->post("/packages/{$package->id}/transfer", [
            'godown_id' => $this->godown->id,
        ])->assertRedirect();

        $package = $package->fresh();
        $this->assertSame($this->godown->id, (int) $package->godown_id);

        // One inward row carrying the package reference…
        $movement = StockMovement::query()->where('package_id', $package->id)->sole();
        $this->assertSame(StockMovement::TYPE_INWARD, $movement->movement_type);
        $this->assertEqualsWithDelta(45.5, $movement->quantity, 0.000001);
        $this->assertSame('PKG '.$package->package_code, $movement->reference);

        // …the balance it implies…
        $this->assertEqualsWithDelta(45.5, StockBalance::query()->firstOrFail()->quantity, 0.000001);

        // …and the package journal entry.
        $this->assertSame(
            1,
            PackageMovement::query()->where('package_id', $package->id)
                ->where('movement_type', PackageMovement::TYPE_TRANSFER)->count(),
        );

        app(StockPostingService::class)->assertInvariants();
    }

    // --------------------------------------------------------- second move

    public function test_a_second_transfer_posts_two_linked_rows_and_moves_the_balance(): void
    {
        $package = $this->makePackage(45.5);
        $this->post("/packages/{$package->id}/transfer", ['godown_id' => $this->godown->id]);
        $location = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->target->id,
            'code' => 'B-01',
            'name' => 'Bin B1',
        ]);

        $this->post("/packages/{$package->id}/transfer", [
            'godown_id' => $this->target->id,
            'location_id' => $location->id,
            'note' => 'Moved for dyeing',
        ])->assertRedirect();

        $rows = StockMovement::query()
            ->where('movement_type', StockMovement::TYPE_TRANSFER)
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $rows);
        $this->assertSame($rows[0]->id, $rows[1]->related_movement_id);
        $this->assertEqualsWithDelta(-45.5, $rows[0]->quantity, 0.000001);
        $this->assertEqualsWithDelta(45.5, $rows[1]->quantity, 0.000001);

        // Source emptied, target holds it, company total unchanged.
        $this->assertEqualsWithDelta(0.0, app(StockPostingService::class)
            ->onHand($this->company->id, $this->product->id, null, $this->godown->id), 0.000001);
        $this->assertEqualsWithDelta(45.5, app(StockPostingService::class)
            ->onHand($this->company->id, $this->product->id, null, $this->target->id, $location->id), 0.000001);
        $this->assertEqualsWithDelta(45.5, app(StockPostingService::class)
            ->onHand($this->company->id, $this->product->id), 0.000001);

        $package = $package->fresh();
        $this->assertSame($this->target->id, (int) $package->godown_id);
        $this->assertSame($location->id, (int) $package->location_id);

        app(StockPostingService::class)->assertInvariants();
    }

    // ----------------------------------------------------------- refusals

    public function test_a_refused_ledger_transfer_rolls_back_the_package_journal_too(): void
    {
        $package = $this->makePackage(45.5);
        $this->post("/packages/{$package->id}/transfer", ['godown_id' => $this->godown->id]);

        // Drain the address's balance below the package's quantity (as a sale
        // would) — the ledger now refuses to hand over 45.5 m.
        app(StockPostingService::class)->issue([
            'company_id' => $this->company->id,
            'product_id' => $this->product->id,
            'godown_id' => $this->godown->id,
            'quantity' => 40,
        ]);

        $journalBefore = PackageMovement::count();

        $response = $this->post("/packages/{$package->id}/transfer", ['godown_id' => $this->target->id]);

        $response->assertSessionHas('error');
        // The package must still be at its old address: both writes share one
        // transaction, so the journal entry that was already written is gone.
        $this->assertSame($this->godown->id, (int) $package->fresh()->godown_id);
        $this->assertSame($journalBefore, PackageMovement::count());
        // Exactly the pre-existing rows survive (first addressing + the
        // deliberate issue); the refused move's two transfer rows were rolled
        // back together with the package journal entry.
        $this->assertSame(2, StockMovement::count());
        $this->assertSame(0, StockMovement::query()
            ->where('movement_type', StockMovement::TYPE_TRANSFER)->count());

        app(StockPostingService::class)->assertInvariants();
    }

    public function test_bad_addresses_and_closed_packages_are_refused(): void
    {
        $package = $this->makePackage(10);

        // location of a different godown
        $otherLocation = Location::create([
            'company_id' => $this->company->id,
            'godown_id' => $this->target->id,
            'code' => 'B-01',
            'name' => 'Bin B1',
        ]);
        $response = $this->post("/packages/{$package->id}/transfer", [
            'godown_id' => $this->godown->id,
            'location_id' => $otherLocation->id,
        ]);
        $response->assertSessionHas('error');

        // foreign godown
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $foreign = Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Theirs']);
        $this->post("/packages/{$package->id}/transfer", ['godown_id' => $foreign->id])
            ->assertSessionHasErrors('godown_id');

        // same address again
        $this->post("/packages/{$package->id}/transfer", ['godown_id' => $this->godown->id]);
        $response = $this->post("/packages/{$package->id}/transfer", ['godown_id' => $this->godown->id]);
        $response->assertSessionHas('error');

        // a closed package cannot move
        app(PackageService::class)->close($package->fresh(), $this->user->id);
        $response = $this->post("/packages/{$package->id}/transfer", ['godown_id' => $this->target->id]);
        $response->assertSessionHas('error');

        // Only the successful first addressing reached the ledger.
        $this->assertSame(1, StockMovement::count());
        $this->assertSame(0, StockMovement::query()
            ->where('movement_type', StockMovement::TYPE_TRANSFER)->count());
    }

    public function test_a_foreign_package_cannot_be_transferred(): void
    {
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $otherType = ProductType::create(['company_id' => $other->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $otherProduct = Product::create([
            'company_id' => $other->id,
            'product_type_id' => $otherType->id,
            'code' => 'OXF9',
            'name' => 'Their Oxford',
        ]);
        $foreign = app(PackageService::class)->create([
            'company_id' => $other->id,
            'package_code' => 'X-0001',
            'package_type_id' => Unit::where('code', 'ROLL')->firstOrFail()->id,
            'product_id' => $otherProduct->id,
            'stock_unit_id' => Unit::where('code', 'M')->firstOrFail()->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => 5,
        ]);

        $this->post("/packages/{$foreign->id}/transfer", ['godown_id' => $this->godown->id])
            ->assertForbidden();

        $this->assertSame(0, StockMovement::count());
    }

    // ----------------------------------------------------------- enquiries

    public function test_the_package_show_page_offers_the_transfer_form(): void
    {
        $package = $this->makePackage(10);

        $this->get("/packages/{$package->id}")
            ->assertOk()
            ->assertSee('Transfer to another address')
            ->assertSee('Dyeing Store');
    }
}
