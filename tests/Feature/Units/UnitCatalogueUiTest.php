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

namespace Tests\Feature\Units;

use App\Models\Company;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\UnitConversion;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unit catalogue screens (PLAN Phase 3 task 3.4): global catalogue CRUD under
 * `units.*`, the relationship editor that enforces the dimension guard as a
 * validation error, actionable delete refusals, and the sidebar entries that
 * switch the module on.
 */
class UnitCatalogueUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Vapi Textiles', 'code' => 'VAP']);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $this->company->id])->save();
        $user->assignRole($role);

        return $user;
    }

    private function unit(string $code): Unit
    {
        return Unit::where('code', $code)->firstOrFail();
    }

    // --------------------------------------------------------------- reading

    public function test_index_lists_the_catalogue_and_relationships(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->get('/units')
            ->assertOk()
            ->assertSee('Unit catalogue')
            ->assertSee('Weight')
            ->assertSee('Kilogram')
            ->assertSee('Conversion relationships')
            ->assertSee('KG', false);
    }

    public function test_index_search_narrows_the_catalogue(): void
    {
        $user = $this->userWithRole('viewer');

        $this->actingAs($user)->get('/units?q=Kilogram')
            ->assertOk()
            ->assertSee('Kilogram')
            ->assertDontSee('Metre');

        $this->actingAs($user)->get('/units?q=zzzz')
            ->assertOk()
            ->assertSee('No units found');
    }

    public function test_viewer_reads_but_never_writes(): void
    {
        $viewer = $this->userWithRole('viewer');
        $kg = $this->unit('KG');

        $this->actingAs($viewer)->get('/units')->assertOk();
        $this->actingAs($viewer)->get('/units/create')->assertForbidden();

        $this->actingAs($viewer)->post('/units', [
            'code' => 'NEW', 'name' => 'New unit', 'unit_category_id' => $kg->unit_category_id,
        ])->assertForbidden();

        $this->actingAs($viewer)->put('/units/'.$kg->id, ['name' => 'Renamed'])->assertForbidden();
        $this->actingAs($viewer)->delete('/units/'.$kg->id)->assertForbidden();
        $this->actingAs($viewer)->post('/units/conversions', [
            'from_unit_id' => $kg->id, 'to_unit_id' => $kg->id, 'factor' => 1,
        ])->assertForbidden();

        $this->assertSame('Kilogram', $kg->fresh()->name);
    }

    public function test_sidebar_offers_the_module_to_anyone_with_units_view(): void
    {
        $response = $this->actingAs($this->userWithRole('viewer'))->get('/dashboard');

        $response->assertOk();
        $response->assertSee(route('units.index'), false);
        $response->assertSee(route('packages.index'), false);
        $response->assertSee('Unit catalogue');
        $response->assertSee('Packages');
    }

    // ------------------------------------------------------------ creating

    public function test_operator_creates_a_unit_with_installation_wide_unique_code(): void
    {
        $packaging = UnitCategory::where('code', 'PKG')->firstOrFail();
        $operator = $this->userWithRole('operator');

        $this->actingAs($operator)->post('/units', [
            'code' => 'pallet',
            'name' => 'Pallet',
            'symbol' => 'plt',
            'unit_category_id' => $packaging->id,
        ])->assertRedirect(route('units.index'));

        $created = Unit::where('code', 'PALLET')->firstOrFail();
        $this->assertSame('Pallet', $created->name);
        $this->assertTrue($created->is_active);

        // …and the same code is refused even though the catalogue is global
        $this->actingAs($operator)->post('/units', [
            'code' => 'PALLET',
            'name' => 'Second pallet',
            'unit_category_id' => $packaging->id,
        ])->assertSessionHasErrors('code');

        $this->assertSame(1, Unit::where('code', 'PALLET')->count());
    }

    public function test_editing_a_unit_saves_and_stays_scoped_to_the_catalogue(): void
    {
        $roll = $this->unit('ROLL');

        $this->actingAs($this->userWithRole('admin'))->put('/units/'.$roll->id, [
            'code' => 'ROLL',
            'name' => 'Cloth roll',
            'symbol' => 'rl',
            'unit_category_id' => $roll->unit_category_id,
        ])->assertRedirect(route('units.index'));

        $this->assertSame('Cloth roll', $roll->fresh()->name);
    }

    // ------------------------------------------------------- relationships

    public function test_defining_a_relationship_writes_both_directions(): void
    {
        $metre = $this->unit('M');
        $fathom = Unit::create([
            'unit_category_id' => $metre->unit_category_id,
            'code' => 'FATH',
            'name' => 'Fathom',
            'symbol' => 'fath',
            'is_base' => false,
            'sort_order' => 90,
        ]);

        $this->actingAs($this->userWithRole('operator'))->post('/units/conversions', [
            'from_unit_id' => $fathom->id,
            'to_unit_id' => $metre->id,
            'factor' => 1.8288,
        ])->assertRedirect(route('units.index'))
            ->assertSessionHas('success');

        $forward = UnitConversion::where('from_unit_id', $fathom->id)->where('to_unit_id', $metre->id)->firstOrFail();
        $reverse = UnitConversion::where('from_unit_id', $metre->id)->where('to_unit_id', $fathom->id)->firstOrFail();

        $this->assertEqualsWithDelta(1.8288, (float) $forward->factor, 0.000001);
        $this->assertEqualsWithDelta(1 / 1.8288, (float) $reverse->factor, 0.000001);
    }

    public function test_cross_dimension_relationship_is_refused_and_writes_nothing(): void
    {
        $kg = $this->unit('KG');
        $metre = $this->unit('M');
        $before = UnitConversion::count();

        $this->actingAs($this->userWithRole('operator'))->post('/units/conversions', [
            'from_unit_id' => $kg->id,
            'to_unit_id' => $metre->id,
            'factor' => 1,
        ])->assertSessionHasErrors('to_unit_id');

        $this->assertSame($before, UnitConversion::count());

        $message = session('errors')->first('to_unit_id');
        $this->assertStringContainsString('different dimensions', (string) $message);
    }

    public function test_package_types_are_not_convertible_even_inside_their_own_category(): void
    {
        $roll = $this->unit('ROLL');
        $bag = $this->unit('BAG');
        $before = UnitConversion::count();

        $this->actingAs($this->userWithRole('operator'))->post('/units/conversions', [
            'from_unit_id' => $roll->id,
            'to_unit_id' => $bag->id,
            'factor' => 2,
        ])->assertSessionHasErrors('from_unit_id');

        $this->assertSame($before, UnitConversion::count());
        $this->assertStringContainsString('Package types', (string) session('errors')->first('from_unit_id'));
    }

    public function test_deleting_a_conversion_removes_both_directions(): void
    {
        $kg = $this->unit('KG');
        $g = $this->unit('G');
        $conversion = UnitConversion::where('from_unit_id', $kg->id)->where('to_unit_id', $g->id)->firstOrFail();

        $this->actingAs($this->userWithRole('admin'))
            ->delete('/units/conversions/'.$conversion->id)
            ->assertRedirect(route('units.index'))
            ->assertSessionHas('success');

        $this->assertSame(0, UnitConversion::where('from_unit_id', $kg->id)->where('to_unit_id', $g->id)->count());
        $this->assertSame(0, UnitConversion::where('from_unit_id', $g->id)->where('to_unit_id', $kg->id)->count());
    }

    // -------------------------------------------------------------- delete

    public function test_deleting_a_referenced_unit_is_refused_with_an_actionable_message(): void
    {
        $kg = $this->unit('KG');

        $this->actingAs($this->userWithRole('admin'))
            ->delete('/units/'.$kg->id)
            ->assertSessionHas('error');

        $this->assertNotNull($kg->fresh(), 'the unit must survive the refused delete');
        $this->assertStringContainsString('used in', (string) session('error'));

        // A unit nobody references deletes cleanly.
        $stray = Unit::create([
            'unit_category_id' => $kg->unit_category_id,
            'code' => 'STRAY',
            'name' => 'Stray unit',
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->delete('/units/'.$stray->id)
            ->assertRedirect(route('units.index'));

        $this->assertNull(Unit::find($stray->id));
    }
}
