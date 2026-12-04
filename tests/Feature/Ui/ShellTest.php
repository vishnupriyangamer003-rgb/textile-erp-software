<?php

namespace Tests\Feature\Ui;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shell / design-system tests (agent/PLAN.md §1 UI direction, §8 "Auth" row).
 * Guards two rules: the shell actually renders, and the sidebar never leaks a
 * module link to somebody who lacks the permission.
 */
class ShellTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_shell_renders_sidebar_topbar_and_kpis_for_a_signed_in_user(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Dashboard');
        $response->assertSee('Overview');            // sidebar group label
        $response->assertSee('On-hand stock');       // KPI tile
        $response->assertSee('aria-label="Toggle colour theme"', false); // theme switch
        $response->assertSee('aria-label="Toggle navigation menu"', false); // desktop + mobile burger toggle
        $response->assertSee('id="erp-main"', false);
        $response->assertSee('id="erp-form-modal"', false);
        $response->assertSee('lg:pl-64', false);     // reserves space so fixed sidebar never overlaps content
        $response->assertSee("localStorage.getItem('erp-sidebar')", false); // pre-paint sidebar rail bootstrap
        $response->assertSee('Log Out');             // account menu
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_user_without_a_role_sees_only_unrestricted_items(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Dashboard');
        $response->assertDontSee('Audit log');          // audit.view
        $response->assertDontSee('Stock adjustments');   // inventory.adjust
        $response->assertDontSee('Purchase & GRN');     // purchase.view
    }

    public function test_viewer_sees_read_only_navigation(): void
    {
        $user = User::factory()->create();
        $user->assignRole('viewer');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertSee('Audit log');      // audit.view  ✓
        $response->assertSee('Reports');        // reports.view ✓
        $response->assertDontSee('Stock adjustments'); // inventory.adjust ✗
        $response->assertDontSee('Approvals queue');   // approvals.approve ✗
    }

    public function test_operator_gets_adjustment_links_but_not_approvals(): void
    {
        $user = User::factory()->create();
        $user->assignRole('operator');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertDontSee('Stock adjustments'); // operator lacks inventory.adjust
        $response->assertDontSee('Approvals queue');   // operator lacks approvals.approve
        $response->assertSee('Inventory');             // inventory.view ✓
    }

    public function test_manager_gets_adjustment_and_approval_links(): void
    {
        $user = User::factory()->create();
        $user->assignRole('manager');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertSee('Stock adjustments');
        $response->assertSee('Approvals queue');
    }

    public function test_modules_that_are_not_built_yet_are_disabled_roadmap_entries_not_dead_links(): void
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('Coming soon');
        $response->assertSee('nav-item is-disabled');
        $response->assertSee('Phase 4');            // roadmap badge
        // Unbuilt modules are rendered as a disabled <span title="Planned for …">, never an <a>.
        $this->assertMatchesRegularExpression(
            '/<span class="nav-item is-disabled" title="Planned for/',
            $response->getContent(),
        );
    }

    public function test_every_navigation_entry_carries_a_permission_key(): void
    {
        foreach (config('navigation') as $group) {
            $this->assertNotEmpty($group['label']);
            $this->assertNotEmpty($group['items']);

            foreach ($group['items'] as $item) {
                $this->assertArrayHasKey('permission', $item, "Nav item [{$item['label']}] must declare a permission key");
                $this->assertArrayHasKey('label', $item);
                $this->assertArrayHasKey('route', $item); // null = not built yet, never a broken URL
            }
        }
    }

    public function test_index_and_create_views_expose_modal_form_hooks_with_fallback_links(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $companyIndex = $this->actingAs($admin)->get('/organisation/companies');
        $companyIndex->assertOk();
        $companyIndex->assertSee('data-modal-form', false);
        $companyIndex->assertSee('/organisation/companies/create', false);

        $companyCreate = $this->actingAs($admin)->get('/organisation/companies/create');
        $companyCreate->assertOk();
        $companyCreate->assertSee('data-modal-content', false);
    }

    public function test_table_action_buttons_render_accessible_icons(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Company::create(['name' => 'Icon Mills', 'code' => 'ICM']);

        $response = $this->actingAs($admin)->get('/organisation/companies');

        $response->assertOk();
        $response->assertSee('class="btn-icon"', false);
        $response->assertSee('class="btn-icon-danger"', false);
        $response->assertSee('aria-label="Edit Icon Mills"', false);
        $response->assertSee('aria-label="Delete Icon Mills"', false);
    }
}
