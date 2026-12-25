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

namespace Tests\Feature\Organisation;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Section;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Organisation masters — PLAN Phase 1.3.
 *
 * Covers: permission gating per action, validation (scoped uniqueness),
 * deactivate-vs-delete rules, and company scope isolation.
 */
class OrganisationMasterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $role, ?int $companyId = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['company_id' => $companyId])->save();
        $user->assignRole($role);

        return $user;
    }

    private function company(string $code = 'ACME', string $name = 'Acme Textiles'): Company
    {
        return Company::create(['name' => $name, 'code' => $code]);
    }

    // ----------------------------------------------------------------- access

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/organisation/companies')->assertRedirect('/login');
    }

    public function test_user_without_a_role_is_forbidden_everywhere(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/organisation/companies')
            ->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->post('/organisation/companies', ['name' => 'X', 'code' => 'X'])
            ->assertForbidden();
    }

    public function test_viewer_can_read_but_cannot_create_update_or_delete(): void
    {
        $viewer = $this->userWithRole('viewer');

        $this->actingAs($viewer)->get('/organisation/companies')->assertOk();
        $this->actingAs($viewer)->get('/organisation/companies/create')->assertForbidden();
        $this->actingAs($viewer)->post('/organisation/companies', ['name' => 'X', 'code' => 'XXX'])->assertForbidden();

        $company = $this->company();
        $this->actingAs($viewer)->put("/organisation/companies/{$company->id}", ['name' => 'Y', 'code' => 'ACME'])->assertForbidden();
        $this->actingAs($viewer)->delete("/organisation/companies/{$company->id}")->assertForbidden();
    }

    public function test_operator_can_create_and_update_but_not_delete(): void
    {
        $operator = $this->userWithRole('operator');

        $this->actingAs($operator)
            ->post('/organisation/companies', ['name' => 'New Mill Co', 'code' => 'NM'])
            ->assertRedirect('/organisation/companies');

        $company = Company::where('code', 'NM')->firstOrFail();
        $this->assertTrue($company->is_active);

        $this->actingAs($operator)
            ->put("/organisation/companies/{$company->id}", ['name' => 'Renamed', 'code' => 'NM', 'is_active' => '0'])
            ->assertRedirect('/organisation/companies');

        $this->assertSame('Renamed', $company->fresh()->name);
        $this->assertFalse($company->fresh()->is_active);

        $this->actingAs($operator)->delete("/organisation/companies/{$company->id}")->assertForbidden();
    }

    // ------------------------------------------------------------ validation

    public function test_company_code_is_required_unique_and_uppercased(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post('/organisation/companies', ['name' => 'No Code'])
            ->assertSessionHasErrors('code');

        $this->actingAs($admin)->post('/organisation/companies', ['name' => 'Acme', 'code' => 'acme'])
            ->assertSessionHasNoErrors();

        $this->assertSame('ACME', Company::first()->code);

        $this->actingAs($admin)->post('/organisation/companies', ['name' => 'Clone', 'code' => 'ACME'])
            ->assertSessionHasErrors('code');

        $this->actingAs($admin)->post('/organisation/companies', ['name' => 'Bad char', 'code' => 'A 1'])
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Company::count());
    }

    public function test_branch_code_uniqueness_is_scoped_to_the_company(): void
    {
        $companyA = $this->company('AAA', 'Company A');
        $companyB = $this->company('BBB', 'Company B');
        $admin = $this->userWithRole('admin', $companyA->id);

        // Same code inside company A → rejected
        $this->actingAs($admin)
            ->post('/organisation/branches', ['name' => 'Mill 1', 'code' => 'MILL'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)
            ->post('/organisation/branches', ['name' => 'Mill 2', 'code' => 'MILL'])
            ->assertSessionHasErrors('code');

        // Same code inside company B (after switching scope) → allowed
        $third = $this->actingAs($admin)
            ->withSession(['current_company_id' => $companyB->id])
            ->post('/organisation/branches', ['name' => 'North mill', 'code' => 'MILL']);

        $third->assertSessionHasNoErrors();

        $this->assertSame(2, Branch::count());
    }

    public function test_department_must_belong_to_a_branch_of_the_current_company(): void
    {
        $companyA = $this->company('AAA', 'Company A');
        $companyB = $this->company('BBB', 'Company B');
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'B mill', 'code' => 'BM']);

        $admin = $this->userWithRole('admin', $companyA->id);

        $this->actingAs($admin)
            ->post('/organisation/departments', ['name' => 'Dyeing', 'code' => 'DYE', 'branch_id' => $branchB->id])
            ->assertSessionHasErrors('branch_id');

        $branchA = Branch::create(['company_id' => $companyA->id, 'name' => 'A mill', 'code' => 'AM']);

        $this->actingAs($admin)
            ->post('/organisation/departments', ['name' => 'Dyeing', 'code' => 'DYE', 'branch_id' => $branchA->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($companyA->id, Department::first()->company_id);
    }

    // ------------------------------------------------------------ scope isolation

    public function test_branches_list_only_shows_the_current_company(): void
    {
        $companyA = $this->company('AAA', 'Company A');
        $companyB = $this->company('BBB', 'Company B');
        Branch::create(['company_id' => $companyA->id, 'name' => 'Alpha Mill', 'code' => 'ALP']);
        Branch::create(['company_id' => $companyB->id, 'name' => 'Beta Mill', 'code' => 'BET']);

        $admin = $this->userWithRole('admin', $companyA->id);

        $response = $this->actingAs($admin)->get('/organisation/branches');

        $response->assertOk();
        $response->assertSee('Alpha Mill');
        $response->assertDontSee('Beta Mill');
    }

    public function test_cross_company_record_urls_are_forbidden(): void
    {
        $companyA = $this->company('AAA', 'Company A');
        $companyB = $this->company('BBB', 'Company B');
        $branchB = Branch::create(['company_id' => $companyB->id, 'name' => 'Beta Mill', 'code' => 'BET']);

        $admin = $this->userWithRole('admin', $companyA->id);

        $this->actingAs($admin)->get("/organisation/branches/{$branchB->id}/edit")->assertForbidden();
        $this->actingAs($admin)
            ->put("/organisation/branches/{$branchB->id}", ['name' => 'Hacked', 'code' => 'BET'])
            ->assertForbidden();
        $this->actingAs($admin)->delete("/organisation/branches/{$branchB->id}")->assertForbidden();

        $this->assertSame('Beta Mill', $branchB->fresh()->name);
    }

    public function test_switching_company_changes_the_scope(): void
    {
        $companyA = $this->company('AAA', 'Company A');
        $companyB = $this->company('BBB', 'Company B');
        Branch::create(['company_id' => $companyA->id, 'name' => 'Alpha Mill', 'code' => 'ALP']);
        Branch::create(['company_id' => $companyB->id, 'name' => 'Beta Mill', 'code' => 'BET']);

        $admin = $this->userWithRole('admin', $companyA->id);

        $this->actingAs($admin)
            ->post('/organisation/switch-company', ['company_id' => $companyB->id])
            ->assertRedirect();

        $response = $this->actingAs($admin)->get('/organisation/branches');
        $response->assertSee('Beta Mill');
        $response->assertDontSee('Alpha Mill');
    }

    public function test_inactive_company_is_rejected_by_the_switcher(): void
    {
        $company = $this->company('ZZZ', 'Retired Co');
        $company->update(['is_active' => false]);

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post('/organisation/switch-company', ['company_id' => $company->id])
            ->assertRedirect();

        $this->assertNull(session('current_company_id'), 'inactive company must not become the scope');
    }

    // -------------------------------------------------- deactivate vs delete

    public function test_company_with_children_cannot_be_deleted_only_deactivated(): void
    {
        $company = $this->company();
        Branch::create(['company_id' => $company->id, 'name' => 'Mill', 'code' => 'M1']);

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->delete("/organisation/companies/{$company->id}")->assertSessionHas('error');
        $this->assertNotNull($company->fresh(), 'company with children must survive the delete attempt');

        $this->actingAs($admin)
            ->put("/organisation/companies/{$company->id}", ['name' => $company->name, 'code' => $company->code, 'is_active' => '0'])
            ->assertSessionHas('success');

        $this->assertFalse($company->fresh()->is_active);
    }

    public function test_branch_with_departments_cannot_be_deleted(): void
    {
        $company = $this->company();
        $admin = $this->userWithRole('admin', $company->id);

        $this->actingAs($admin)
            ->post('/organisation/branches', ['name' => 'Mill', 'code' => 'M1'])
            ->assertSessionHas('success');

        $branch = Branch::first();
        Department::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Weaving', 'code' => 'WEAV']);

        $this->actingAs($admin)->delete("/organisation/branches/{$branch->id}")->assertSessionHas('error');
        $this->assertNotNull($branch->fresh());

        // Deleting the department first empties the branch → then delete works.
        $this->actingAs($admin)->delete('/organisation/departments/'.Department::first()->id)->assertSessionHas('success');
        $this->actingAs($admin)->delete("/organisation/branches/{$branch->id}")->assertSessionHas('success');
        $this->assertNull($branch->fresh());
    }

    public function test_section_delete_is_immediate_once_standalone(): void
    {
        $company = $this->company();
        $admin = $this->userWithRole('admin', $company->id);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Mill', 'code' => 'M1']);
        $department = Department::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Weaving', 'code' => 'WEAV']);
        $section = Section::create(['company_id' => $company->id, 'department_id' => $department->id, 'name' => 'Warp', 'code' => 'WARP']);

        $this->actingAs($admin)->delete("/organisation/sections/{$section->id}")->assertSessionHas('success');
        $this->assertNull($section->fresh());
    }

    // ------------------------------------------------------------- form pages

    public function test_form_pages_render_for_an_admin(): void
    {
        $company = $this->company();
        $admin = $this->userWithRole('admin', $company->id);
        $branch = Branch::create(['company_id' => $company->id, 'name' => 'Mill', 'code' => 'M1']);
        $department = Department::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'name' => 'Weaving', 'code' => 'WEAV']);

        $this->actingAs($admin)->get('/organisation/companies/create')->assertOk()->assertSee('New company');
        $this->actingAs($admin)->get('/organisation/branches/create')->assertOk()->assertSee('New branch');
        $this->actingAs($admin)->get('/organisation/departments/create')->assertOk()->assertSee('New department');
        $this->actingAs($admin)->get('/organisation/sections/create')->assertOk()->assertSee('New section');

        $this->actingAs($admin)->get("/organisation/companies/{$company->id}/edit")->assertOk();
        $this->actingAs($admin)->get("/organisation/branches/{$branch->id}/edit")->assertOk();
        $this->actingAs($admin)->get("/organisation/departments/{$department->id}/edit")->assertOk();

        // Tab bar links all four screens together
        $this->actingAs($admin)->get('/organisation/companies')
            ->assertOk()
            ->assertSee(route('organisation.branches.index'), false)
            ->assertSee(route('organisation.sections.index'), false);
    }
}
