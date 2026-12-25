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

namespace Tests\Feature\HumanError;

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class HumanInteractionTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private ProductType $pt;

    private Category $cat;

    private Unit $metre;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UnitCatalogueSeeder::class]);

        $this->company = Company::create(['code' => 'HINT', 'name' => 'Interaction Mill']);
        $this->admin = User::factory()->create(['company_id' => $this->company->id]);
        $this->admin->assignRole('admin');

        $this->metre = Unit::where('code', 'M')->firstOrFail();
        $this->pt = ProductType::create(['company_id' => $this->company->id, 'code' => 'FG', 'name' => 'Finished', 'is_finished_good' => true]);
        $this->cat = Category::create(['company_id' => $this->company->id, 'product_type_id' => $this->pt->id, 'code' => 'FAB', 'name' => 'Fabric']);
    }

    public function test_double_submit_and_whitespace_only_fields_behave_safely(): void
    {
        // Whitespace-only required fields are rejected cleanly with validation errors.
        $this->actingAs($this->admin)
            ->post(route('masters.products.store'), [
                'code' => '   ',
                'name' => '   ',
                'category_id' => $this->cat->id,
                'product_type_id' => $this->pt->id,
                'base_unit_id' => $this->metre->id,
                'stock_unit_id' => $this->metre->id,
            ])
            ->assertSessionHasErrors(['code', 'name']);

        $payload = [
            'code' => 'DBL-001',
            'name' => 'Double Submit Cloth',
            'category_id' => $this->cat->id,
            'product_type_id' => $this->pt->id,
            'base_unit_id' => $this->metre->id,
            'stock_unit_id' => $this->metre->id,
        ];

        // First submit succeeds.
        $this->actingAs($this->admin)->post(route('masters.products.store'), $payload)
            ->assertRedirect();

        // Second identical submit fails cleanly on unique code (never duplicates or 500s).
        $this->actingAs($this->admin)->post(route('masters.products.store'), $payload)
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Product::query()->forCompany($this->company->id)->where('code', 'DBL-001')->count());
    }

    public function test_stale_csrf_redirects_with_friendly_flash_instead_of_crashing(): void
    {
        Route::middleware('web')->post('/_test/csrf-expired', static function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        });

        $res = $this->post('/_test/csrf-expired');

        $res->assertRedirect(route('login'));
        $res->assertSessionHas('error');
    }

    public function test_back_button_cache_control_headers_and_logout_protection(): void
    {
        $res = $this->actingAs($this->admin)->get('/dashboard');
        $res->assertOk();

        $cacheControl = strtolower((string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);

        $this->post('/logout')->assertRedirect('/');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_formatted_or_unit_pasted_numeric_input_fails_validation_without_500(): void
    {
        foreach (['1,000.5', '12kg'] as $badQty) {
            $res = $this->actingAs($this->admin)
                ->post(route('packages.store'), [
                    'package_code' => 'PKG-NUM-'.md5($badQty),
                    'package_type_id' => Unit::where('code', 'ROLL')->firstOrFail()->id,
                    'product_id' => Product::create([
                        'company_id' => $this->company->id,
                        'code' => 'P-'.substr(md5($badQty), 0, 6),
                        'name' => 'Num Test '.$badQty,
                        'category_id' => $this->cat->id,
                        'product_type_id' => $this->pt->id,
                        'base_unit_id' => $this->metre->id,
                        'stock_unit_id' => $this->metre->id,
                    ])->id,
                    'stock_unit_id' => $this->metre->id,
                    'quantity_type' => 'actual',
                    'original_quantity' => $badQty,
                ]);

            $res->assertSessionHasErrors('original_quantity');
        }
    }

    public function test_destructive_forms_use_data_confirm_and_no_inline_confirm_calls(): void
    {
        Product::create([
            'company_id' => $this->company->id,
            'code' => 'DEL-001',
            'name' => 'Confirm Guard Cloth',
            'category_id' => $this->cat->id,
            'product_type_id' => $this->pt->id,
            'base_unit_id' => $this->metre->id,
            'stock_unit_id' => $this->metre->id,
        ]);

        $res = $this->actingAs($this->admin)->get(route('masters.products.index'));
        $res->assertOk();
        $res->assertSee('data-confirm=', false);
        $res->assertDontSee('onclick="return confirm(', false);
    }
}
