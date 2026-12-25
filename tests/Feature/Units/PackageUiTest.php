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
use App\Models\InventoryPackage;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use App\Support\Units\PackageService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Package screens (PLAN Phase 3 task 3.4, doc §6.3/§6.4): company-scoped
 * listing, creation with unit-role validation, and every journal operation
 * (issue, split, relabel, merge, close, reject) driven through HTTP.
 */
class PackageUiTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(UnitCatalogueSeeder::class);

        $this->company = Company::create(['name' => 'Surat Fabrics', 'code' => 'SUR']);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);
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

    /** @return array<string, mixed> */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'product_id' => $this->product->id,
            'package_type_id' => $this->unit('ROLL')->id,
            'stock_unit_id' => $this->unit('M')->id,
            'quantity_type' => 'actual',
            'original_quantity' => 45.5,
        ], $overrides);
    }

    private function makePackage(float $quantity = 45.5, array $overrides = []): InventoryPackage
    {
        return app(PackageService::class)->create(array_merge([
            'company_id' => $this->company->id,
            'package_type_id' => $this->unit('ROLL')->id,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit('M')->id,
            'quantity_type' => 'actual',
            'original_quantity' => $quantity,
        ], $overrides));
    }

    // --------------------------------------------------------- permissions

    public function test_guest_is_redirected_from_the_package_screens(): void
    {
        $package = $this->makePackage();

        $this->get('/packages')->assertRedirect('/login');
        $this->get('/packages/create')->assertRedirect('/login');
        $this->get('/packages/'.$package->id)->assertRedirect('/login');
        $this->post('/packages', $this->validPayload())->assertRedirect('/login');
    }

    public function test_viewer_reads_packages_but_never_operates_on_them(): void
    {
        $package = $this->makePackage();
        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)->get('/packages')->assertOk()->assertSee($package->package_code);
        $this->actingAs($viewer)->get('/packages/'.$package->id)->assertOk()->assertSee('Movement journal');

        $this->actingAs($viewer)->post('/packages', $this->validPayload())->assertForbidden();
        $this->actingAs($viewer)->post('/packages/'.$package->id.'/issue', ['quantity' => 1])->assertForbidden();
        $this->actingAs($viewer)->post('/packages/'.$package->id.'/close')->assertForbidden();
        $this->actingAs($viewer)->post('/packages/'.$package->id.'/split', ['quantities' => '5'])->assertForbidden();

        $this->assertSame(45.5, $package->fresh()->available_quantity);
        $this->assertSame(1, InventoryPackage::count());
    }

    public function test_packages_lists_only_the_current_company(): void
    {
        $mine = $this->makePackage();

        $otherCompany = Company::create(['name' => 'Other Mills', 'code' => 'OTH']);
        $otherProduct = Product::create([
            'company_id' => $otherCompany->id,
            'product_type_id' => ProductType::create(['company_id' => $otherCompany->id, 'code' => 'FAB', 'name' => 'Fabric'])->id,
            'code' => 'X1',
            'name' => 'Foreign cloth',
        ]);
        $foreign = $this->makePackage(10, ['package_code' => 'FOREIGN', 'product_id' => $otherProduct->id, 'company_id' => $otherCompany->id]);

        $response = $this->actingAs($this->userWithRole('viewer'))->get('/packages');

        $response->assertOk();
        $response->assertSee($mine->package_code);
        $response->assertDontSee($foreign->package_code);

        // …and a foreign package cannot be opened at all
        $this->actingAs($this->userWithRole('admin'))->get('/packages/'.$foreign->id)->assertForbidden();
        $this->actingAs($this->userWithRole('admin'))
            ->post('/packages/'.$foreign->id.'/issue', ['quantity' => 1])->assertForbidden();
    }

    // ------------------------------------------------------------ creating

    public function test_operator_creates_a_package_that_starts_journaled(): void
    {
        $operator = $this->userWithRole('operator');

        $this->actingAs($operator)->post('/packages', $this->validPayload([
            'package_code' => 'R-100',
            'note' => 'Against GRN-204',
        ]))->assertRedirect();

        $package = InventoryPackage::where('package_code', 'R-100')->firstOrFail();

        $this->assertSame(45.5, $package->original_quantity);
        $this->assertSame(45.5, $package->available_quantity);
        $this->assertSame(InventoryPackage::STATUS_OPEN, $package->status);
        $this->assertSame($this->company->id, $package->company_id);

        $movement = $package->movements()->firstOrFail();
        $this->assertSame(PackageMovement::TYPE_CREATE, $movement->movement_type);
        $this->assertSame(0.0, $movement->available_before);
        $this->assertSame(45.5, $movement->available_after);
        $this->assertEquals($operator->id, $movement->user_id);

        $this->actingAs($operator)->get('/packages/'.$package->id)
            ->assertOk()
            ->assertSee('R-100')
            ->assertSee('create');
    }

    public function test_wrong_unit_roles_are_refused_as_validation_errors(): void
    {
        $operator = $this->userWithRole('operator');

        // kg is a measurement, not a package type
        $this->actingAs($operator)->post('/packages', $this->validPayload([
            'package_type_id' => $this->unit('KG')->id,
        ]))->assertSessionHasErrors('package_type_id');

        // a bale is packaging, not the measurement quantities are expressed in
        $this->actingAs($operator)->post('/packages', $this->validPayload([
            'stock_unit_id' => $this->unit('BALE')->id,
        ]))->assertSessionHasErrors('stock_unit_id');

        // a standard package must declare its standard quantity
        $this->actingAs($operator)->post('/packages', $this->validPayload([
            'quantity_type' => 'standard',
            'standard_quantity' => null,
        ]))->assertSessionHasErrors('standard_quantity');

        // another company's product can never be packaged
        $foreignCompany = Company::create(['name' => 'Foreign', 'code' => 'FGR']);
        $foreignProduct = Product::create([
            'company_id' => $foreignCompany->id,
            'product_type_id' => ProductType::create(['company_id' => $foreignCompany->id, 'code' => 'FAB', 'name' => 'Fabric'])->id,
            'code' => 'Z1',
            'name' => 'Foreign',
        ]);
        $this->actingAs($operator)->post('/packages', $this->validPayload([
            'product_id' => $foreignProduct->id,
        ]))->assertSessionHasErrors('product_id');

        $this->assertSame(0, InventoryPackage::count());
    }

    public function test_the_package_form_renders_with_the_catalogue_choices(): void
    {
        $this->actingAs($this->userWithRole('viewer'))
            ->get('/packages/create')
            ->assertOk()
            ->assertSee('Package type')
            ->assertSee('Cotton Poplin')
            ->assertSee('ROLL')
            ->assertSee('Stock unit');
    }

    // ----------------------------------------------------------- operations

    public function test_partial_issue_updates_the_journal_and_the_remainder(): void
    {
        $package = $this->makePackage();
        $user = $this->userWithRole('operator');

        $this->actingAs($user)->post('/packages/'.$package->id.'/issue', [
            'quantity' => 10.25,
            'reference' => 'SO-114',
        ])->assertSessionHas('success');

        $fresh = $package->fresh();
        $this->assertSame(35.25, $fresh->available_quantity);

        $issue = $fresh->movements()->orderByDesc('id')->firstOrFail();
        $this->assertSame(PackageMovement::TYPE_PARTIAL_ISSUE, $issue->movement_type);
        $this->assertSame(10.25, $issue->quantity);
        $this->assertSame('SO-114', $issue->reference);
        $this->assertEquals($user->id, $issue->user_id);
    }

    public function test_over_issue_is_refused_with_a_flash_message_and_changes_nothing(): void
    {
        $package = $this->makePackage();

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/issue', ['quantity' => 50])
            ->assertSessionHas('error');

        $this->assertStringContainsString('45.5 available', (string) session('error'));
        $this->assertSame(45.5, $package->fresh()->available_quantity);
        $this->assertSame(1, $package->movements()->count());
    }

    public function test_split_creates_children_and_keeps_the_aggregate(): void
    {
        $package = $this->makePackage();
        $before = app(PackageService::class)->aggregateAvailable($this->company->id, $this->product->id);

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/split', ['quantities' => '20, 25.5'])
            ->assertSessionHas('success');

        $fresh = $package->fresh();
        $this->assertSame(0.0, $fresh->available_quantity);
        $this->assertSame(2, $fresh->children()->count());

        foreach ($fresh->children as $child) {
            $this->assertSame($package->id, $child->parent_package_id);
            $this->assertSame('split', $child->lineage);
        }

        $this->assertSame($before, app(PackageService::class)->aggregateAvailable($this->company->id, $this->product->id));
        $this->assertTrue(app(PackageService::class)->reconciles($fresh));
    }

    public function test_split_needs_at_least_one_positive_quantity(): void
    {
        $package = $this->makePackage();

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/split', ['quantities' => '   '])
            ->assertSessionHas('error');

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/split', ['quantities' => 'abc'])
            ->assertSessionHas('error');

        $this->assertSame(45.5, $package->fresh()->available_quantity);
    }

    public function test_relabel_changes_the_code_and_refuses_duplicates(): void
    {
        $package = $this->makePackage();
        $other = $this->makePackage(10, ['package_code' => 'TAKEN']);

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/relabel', ['package_code' => 'renamed-roll'])
            ->assertSessionHas('success');

        $this->assertSame('renamed-roll', $package->fresh()->package_code);

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/relabel', ['package_code' => 'TAKEN'])
            ->assertSessionHasErrors('package_code');

        $this->assertSame($other->fresh()->package_code, 'TAKEN');
    }

    public function test_merge_joins_two_packages_into_one(): void
    {
        $target = $this->makePackage();
        $source = $this->makePackage(20);

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$target->id.'/merge', ['target_id' => $source->id])
            ->assertSessionHas('success');

        // source merged into target: the shown package is the target here
        $this->assertSame(65.5, $source->fresh()->available_quantity);
        $this->assertSame(0.0, $target->fresh()->available_quantity);
        $this->assertSame(InventoryPackage::STATUS_CLOSED, $target->fresh()->status);
    }

    public function test_closing_a_package_stops_further_issues(): void
    {
        $package = $this->makePackage();

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/close')
            ->assertSessionHas('success');

        $this->assertSame(InventoryPackage::STATUS_CLOSED, $package->fresh()->status);

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/issue', ['quantity' => 1])
            ->assertSessionHas('error');

        $this->assertSame(45.5, $package->fresh()->available_quantity);
    }

    public function test_rejection_needs_a_reason_and_is_journaled(): void
    {
        $package = $this->makePackage();

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/reject', ['reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->userWithRole('operator'))
            ->post('/packages/'.$package->id.'/reject', ['reason' => 'Water damage'])
            ->assertSessionHas('success');

        $fresh = $package->fresh();
        $this->assertSame(InventoryPackage::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Water damage', $fresh->movements()->orderByDesc('id')->firstOrFail()->note);
    }
}
