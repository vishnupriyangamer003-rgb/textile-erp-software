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

namespace Tests\Feature\Ui;

use App\Models\Company;
use App\Models\SuperAdmin\XCustomMenu;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PLAN Phase 21.1 — sidebar menu search for every login.
 *
 * The search box only ever hides and shows items the server already rendered
 * for this user, so typing a privileged menu name can never reveal a route the
 * user is not allowed to open, and one company's custom menu can never appear
 * in another company's sidebar.
 */
class MenuSearchTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $viewer;

    private User $operator;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'MSA', 'name' => 'Menu Mill A', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'MSB', 'name' => 'Menu Mill B', 'is_active' => true]);

        $this->viewer = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->viewer->assignRole('viewer');

        $this->operator = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->operator->assignRole('operator');

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');
    }

    public function test_every_login_gets_a_search_box_over_its_own_rendered_menus(): void
    {
        foreach ([$this->viewer, $this->operator, $this->superAdmin] as $user) {
            $response = $this->actingAs($user)->get('/dashboard');

            $response->assertOk();
            $response->assertSee('press / to focus');
            $response->assertSee('x-ref="menuSearch"', false);
            $response->assertSee('@keydown.window', false);
            $response->assertSee('aria-label="Clear menu search"', false);
            $response->assertSee('No menu matches', false);
            $response->assertSee('data-menu-label="Dashboard"', false);
        }
    }

    public function test_viewer_search_only_contains_permitted_items_and_never_hidden_routes(): void
    {
        $response = $this->actingAs($this->viewer)->get('/dashboard');

        $response->assertOk();

        // Rendered (therefore searchable)…
        $response->assertSee('data-menu-label="Dashboard"', false);
        $response->assertSee('data-menu-label="Shop floor"', false);

        // …never rendered, so no query can surface it.
        $response->assertDontSee('Stock adjustments');       // inventory.adjust ✗ for viewer
        $response->assertDontSee('Approvals queue');         // approvals.approve ✗ for viewer
        $response->assertDontSee('Super-Admin Control');     // super-admin only
        $response->assertDontSee(route('inventory.adjustments.create'), false);

        // What the viewer may open stays searchable.
        $response->assertSee('data-menu-label="Audit log"', false);
    }

    public function test_operator_search_still_misses_routes_it_cannot_open(): void
    {
        $response = $this->actingAs($this->operator)->get('/dashboard');

        $response->assertOk();
        // Blade escapes `&` in the attribute, so search for the escaped form.
        $response->assertSee('data-menu-label="Purchases &amp; Receipts"', false);
        $response->assertDontSee('Stock adjustments');       // operator lacks inventory.adjust
        $response->assertDontSee('Approvals queue');         // operator lacks approvals.approve
        $response->assertDontSee('Super-Admin Control');
    }

    public function test_company_a_custom_menu_is_searchable_only_inside_company_a(): void
    {
        XCustomMenu::create([
            'company_id' => $this->companyA->id,
            'group_label' => 'Floor extras',
            'label' => 'Loom efficiency board',
            'icon' => 'chart',
            'target_url' => '/dashboard',
            'required_permission' => null,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $inA = $this->actingAs($this->viewer)->get('/dashboard');
        $inA->assertOk();
        $inA->assertSee('data-menu-label="Loom efficiency board"', false);

        // Same viewer role, other company: the custom menu is not in the DOM,
        // so searching for it can only ever produce the empty state. The
        // session's switched company is flushed so this request really is
        // company B's sidebar (the array session store survives requests).
        $this->flushSession();

        $otherCompanyViewer = User::factory()->create(['company_id' => $this->companyB->id]);
        $otherCompanyViewer->assignRole('viewer');

        $inB = $this->actingAs($otherCompanyViewer)->get('/dashboard');
        $inB->assertOk();
        $inB->assertDontSee('Loom efficiency board');
    }

    public function test_super_admin_platform_group_is_searchable_but_only_for_super_admins(): void
    {
        $asSuperAdmin = $this->actingAs($this->superAdmin)->get('/dashboard');
        $asSuperAdmin->assertOk();
        $asSuperAdmin->assertSee('data-menu-label="Companies"', false);
        $asSuperAdmin->assertSee('data-menu-label="All Companies"', false);

        $asViewer = $this->actingAs($this->viewer)->get('/dashboard');
        $asViewer->assertOk();
        $asViewer->assertDontSee('Platform Control');
    }
}
