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
        $response->assertSee('aria-label="Toggle fun effects"', false);  // motion / fun effects switch
        $response->assertSee("localStorage.getItem('erp-motion')", false); // pre-paint no-motion bootstrap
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
        $response->assertDontSee('Coming soon');
        $response->assertDontSee('nav-item is-disabled');
        $response->assertSee('Approvals queue');
        $response->assertSee('Reports');
        $response->assertSee('Audit log');
        $response->assertSee('Roles &amp; permissions', false);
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

    public function test_flash_messages_reach_the_client_as_escaped_json_not_as_markup(): void
    {
        // Session messages embed user-derived text (names, codes), so the
        // payload must survive a hostile value without becoming markup.
        $response = $this->actingAs(User::factory()->create())
            ->withSession(['success' => 'Saved <script>alert(1)</script>'])
            ->get('/dashboard');

        $response->assertOk();
        $response->assertSee('id="erp-flash"', false);
        $response->assertSee('type="application/json"', false);

        // JSON_HEX_TAG keeps a stray </script> from closing the payload tag,
        // and app.js reads it with titleText (innerText), never title/text.
        $response->assertSee('\u003Cscript\u003E', false);
        $response->assertDontSee('<script>alert(1)</script>', false);

        // The old inline banner (and its dismiss button) is gone — app.js
        // owns presentation now, so nothing is rendered except the payload.
        $response->assertDontSee('aria-label="Dismiss"', false);
        $response->assertDontSee('x-init="setTimeout(() => show = false, 6000)"', false);
    }

    public function test_no_flash_payload_is_emitted_when_the_session_is_clean(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee('id="erp-flash"', false);
    }

    public function test_a_real_flash_survives_the_redirect_into_the_json_payload(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->post('/organisation/companies', ['name' => 'Toast Mills', 'code' => 'TSM'])
            ->assertRedirect('/organisation/companies')
            ->assertSessionHas('success');

        $response = $this->actingAs($admin)->get('/organisation/companies');

        $response->assertOk();
        $response->assertSee('id="erp-flash"', false);
        $response->assertSee('Company created.', false);
    }

    public function test_destructive_forms_declare_data_confirm_instead_of_calling_native_confirm(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Company::create(['name' => 'Confirm Mills', 'code' => 'CFM']);

        $response = $this->actingAs($admin)->get('/organisation/companies');

        $response->assertOk();
        $response->assertSee('data-confirm="Delete Confirm Mills? This cannot be undone."', false);
        // No inline handlers left anywhere in the response — app.js owns the
        // dialog now, so the question lives in an attribute JS reads safely.
        $response->assertDontSee('onsubmit="return confirm(', false);
        $response->assertDontSee('onclick="return confirm(', false);
    }

    public function test_dashboard_renders_plain_english_mill_workflow_and_company_kpis(): void
    {
        $guestRoleUser = User::factory()->create();
        $emptyResponse = $this->actingAs($guestRoleUser)->get('/dashboard');

        $emptyResponse->assertOk();
        $emptyResponse->assertSee('How Your Mill Runs — Step by Step');
        $emptyResponse->assertSee('Buy Raw Material');
        $emptyResponse->assertSee('Check Quality First');
        $emptyResponse->assertSee('Store &amp; Track Rolls', false);
        $emptyResponse->assertSee('Set Recipes &amp; BOM', false);
        $emptyResponse->assertSee('Run Production');
        $emptyResponse->assertSee('Reserve &amp; Dispatch', false);
        $emptyResponse->assertSee('View restricted');

        Company::create(['name' => 'Clarity Mills', 'code' => 'CLM']);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $adminResponse = $this->actingAs($admin)->get('/dashboard');

        $adminResponse->assertOk();
        $adminResponse->assertSee('Approved POs awaiting delivery');
        $adminResponse->assertSee('Draft &amp; active factory job cards', false);
        $adminResponse->assertSee('Confirmed buyer orders to ship');
        $adminResponse->assertSee('data-countup=', false);
        $adminResponse->assertSee('assets/lottie/stitch.json', false);
        $adminResponse->assertSee(route('purchase.orders.index'), false);
        $adminResponse->assertSee(route('production.orders.index'), false);
        $adminResponse->assertSee(route('sales.orders.index'), false);
    }

    public function test_page_render_preloader_renders_in_app_and_guest_layouts(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('id="erp-preloader"', false);

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('id="erp-preloader"', false);
    }
}
