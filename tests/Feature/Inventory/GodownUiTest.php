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
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Godown/location screens (PLAN Phase 4 task 4.2, doc §7): company-scoped
 * address master with per-godown bins, permission-gated by `inventory.*`,
 * deleting refused while stock history exists (deactivate instead).
 */
class GodownUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['name' => 'Ledger Mills', 'code' => 'LDM']);
        $this->actingAs($this->userWith('admin'));
    }

    private function userWith(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    // ------------------------------------------------------------ listing

    public function test_guest_is_redirected_and_a_viewer_sees_but_cannot_change(): void
    {
        // setUp() authenticates an admin — drop the guard to observe a guest.
        $this->app['auth']->forgetGuards();

        $this->get('/inventory/godowns')->assertRedirect('/login');

        $this->actingAs($this->userWith('viewer'))->get('/inventory/godowns')->assertOk();
    }

    public function test_a_godown_is_created_shown_and_updated(): void
    {
        $this->post('/inventory/godowns', ['code' => 'gw1', 'name' => 'Main Store'])
            ->assertRedirect('/inventory/godowns');

        $godown = Godown::where('code', 'GW1')->firstOrFail(); // uppercased
        $this->assertSame($this->company->id, $godown->company_id);

        $this->get('/inventory/godowns')->assertOk()->assertSee('Main Store');

        $this->put("/inventory/godowns/{$godown->id}", ['code' => 'GW1', 'name' => 'Central Store'])
            ->assertRedirect('/inventory/godowns');

        $this->assertSame('Central Store', $godown->fresh()->name);
    }

    public function test_code_uniqueness_is_scoped_to_the_company(): void
    {
        Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Taken']);

        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        Godown::create(['company_id' => $other->id, 'code' => 'GW1', 'name' => 'Theirs']);

        $this->from('/inventory/godowns/create')
            ->post('/inventory/godowns', ['code' => 'GW1', 'name' => 'Duplicate'])
            ->assertRedirect('/inventory/godowns/create')
            ->assertSessionHasErrors('code');

        $this->assertSame(2, Godown::count()); // one per company — both kept
    }

    public function test_editing_a_foreign_godown_is_403(): void
    {
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $foreign = Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Theirs']);

        $this->get("/inventory/godowns/{$foreign->id}/edit")->assertForbidden();
        $this->put("/inventory/godowns/{$foreign->id}", ['code' => 'GW9', 'name' => 'Renamed'])->assertForbidden();
        $this->delete("/inventory/godowns/{$foreign->id}")->assertForbidden();

        $this->assertSame('Theirs', $foreign->fresh()->name);
    }

    public function test_index_only_lists_this_companys_godowns(): void
    {
        Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'My Store']);
        $other = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        Godown::create(['company_id' => $other->id, 'code' => 'GW9', 'name' => 'Their Store']);

        $this->get('/inventory/godowns')
            ->assertOk()
            ->assertSee('My Store')
            ->assertDontSee('Their Store');
    }

    // ------------------------------------------------------------ deletion

    public function test_an_empty_godown_can_be_deleted(): void
    {
        $godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Scrap Store']);

        $this->delete("/inventory/godowns/{$godown->id}")->assertRedirect('/inventory/godowns');

        $this->assertNull(Godown::find($godown->id));
    }

    public function test_a_godown_with_stock_history_refuses_deletion_and_keeps_working(): void
    {
        $godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);
        StockBalance::create([
            'company_id' => $this->company->id,
            'product_id' => $this->seededProductId(),
            'godown_id' => $godown->id,
            'quantity' => 10,
        ]);

        $this->from('/inventory/godowns')
            ->delete("/inventory/godowns/{$godown->id}")
            ->assertRedirect('/inventory/godowns')
            ->assertSessionHas('error');

        $this->assertNotNull(Godown::find($godown->id));
    }

    // ------------------------------------------------------------ locations

    public function test_locations_are_added_renamed_and_removed_under_a_godown(): void
    {
        $godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);

        $this->post("/inventory/godowns/{$godown->id}/locations", ['code' => 'a-01', 'name' => 'Rack A1'])
            ->assertRedirect('/inventory/godowns');

        $location = Location::where('code', 'A-01')->firstOrFail(); // uppercased
        $this->assertSame($godown->id, $location->godown_id);
        $this->assertSame($this->company->id, $location->company_id);

        $this->get('/inventory/godowns')->assertOk()->assertSee('Rack A1');

        $this->put("/inventory/locations/{$location->id}", ['code' => 'A-01', 'name' => 'Shelf A1'])
            ->assertRedirect('/inventory/godowns');
        $this->assertSame('Shelf A1', $location->fresh()->name);

        $this->delete("/inventory/locations/{$location->id}")->assertRedirect('/inventory/godowns');
        $this->assertNull(Location::find($location->id));
    }

    public function test_location_codes_are_unique_per_godown_not_per_company(): void
    {
        $first = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main']);
        $second = Godown::create(['company_id' => $this->company->id, 'code' => 'GW2', 'name' => 'Annex']);

        Location::create(['company_id' => $this->company->id, 'godown_id' => $first->id, 'code' => 'A-01', 'name' => 'Rack A1']);

        // The same rack code may exist in another godown…
        $this->post("/inventory/godowns/{$second->id}/locations", ['code' => 'A-01', 'name' => 'Rack A1'])
            ->assertRedirect('/inventory/godowns');
        $this->assertSame(2, Location::count());

        // …but never twice in the same one.
        $this->from('/inventory/godowns')
            ->post("/inventory/godowns/{$first->id}/locations", ['code' => 'A-01', 'name' => 'Duplicate'])
            ->assertRedirect('/inventory/godowns')
            ->assertSessionHasErrors('code');
    }

    public function test_a_location_with_stock_history_cannot_be_deleted(): void
    {
        $godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main']);
        $location = Location::create(['company_id' => $this->company->id, 'godown_id' => $godown->id, 'code' => 'A-01', 'name' => 'Rack A1']);

        StockBalance::create([
            'company_id' => $this->company->id,
            'product_id' => $this->seededProductId(),
            'godown_id' => $godown->id,
            'location_id' => $location->id,
            'quantity' => 5,
        ]);

        $this->from('/inventory/godowns')
            ->delete("/inventory/locations/{$location->id}")
            ->assertRedirect('/inventory/godowns')
            ->assertSessionHas('error');

        $this->assertNotNull(Location::find($location->id));
    }

    // -------------------------------------------------------------- roles

    public function test_role_gate_matches_the_inventory_permissions(): void
    {
        $godown = Godown::create(['company_id' => $this->company->id, 'code' => 'GW1', 'name' => 'Main Store']);

        // viewer: may list, may not create/update/adjust
        $this->actingAs($this->userWith('viewer'));
        $this->get('/inventory/godowns')->assertOk();
        $this->get('/inventory/godowns/create')->assertForbidden();
        $this->post('/inventory/godowns', ['code' => 'GW2', 'name' => 'X'])->assertForbidden();
        $this->delete("/inventory/godowns/{$godown->id}")->assertForbidden();

        // operator: may create + edit, still no deletion (adjust)
        $this->actingAs($this->userWith('operator'));
        $this->get('/inventory/godowns/create')->assertOk();
        $this->delete("/inventory/godowns/{$godown->id}")->assertForbidden();

        // manager: holds view/create/update/adjust — the delete is allowed
        $this->actingAs($this->userWith('manager'));
        $this->delete("/inventory/godowns/{$godown->id}")->assertRedirect('/inventory/godowns');
        $this->assertNull(Godown::find($godown->id));
    }

    public function test_the_sidebar_links_to_the_live_godown_screen(): void
    {
        $response = $this->get('/dashboard');

        $response->assertOk();
        $response->assertSee('href="'.route('inventory.godowns.index').'"', false);
    }

    // -------------------------------------------------------------- helpers

    private function seededProductId(): int
    {
        $type = ProductType::create([
            'company_id' => $this->company->id,
            'code' => 'FAB',
            'name' => 'Fabric',
        ]);

        return Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ])->id;
    }
}
