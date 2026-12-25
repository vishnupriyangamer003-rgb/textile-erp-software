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

namespace Tests\Feature\SuperAdmin;

use App\Models\Company;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XCompanyConnection;
use App\Models\SuperAdmin\XCompanyPlan;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\User;
use App\Support\SuperAdmin\CompanyLifecycleService;
use App\Support\SuperAdmin\CompanyOffboardService;
use App\Support\SuperAdmin\CompanyPlanService;
use App\Support\SuperAdmin\CompanyProvisionService;
use App\Support\SuperAdmin\ImpersonationService;
use App\Support\SuperAdmin\SuperAdminException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CompanyLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $adminA;

    private XSubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'LIFE_A', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'LIFE_B', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create([
            'company_id' => $this->companyA->id,
            'email' => 'admin@alphamill.test',
            'password' => Hash::make('SecretPass#2026'),
        ]);
        $this->adminA->assignRole('admin');

        $this->plan = XSubscriptionPlan::create([
            'code' => 'STARTER',
            'name' => 'Starter Mill',
            'module_bundle' => ['masters' => true, 'inventory' => true],
            'limits' => ['max_users' => 25],
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_non_super_admin_receives_403_on_all_lifecycle_routes(): void
    {
        $this->actingAs($this->adminA)
            ->post(route('superadmin.companies.provision'), ['name' => 'X'])
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->put(route('superadmin.plan.trial.extend', $this->companyA), ['days' => 7, 'reason' => 'no'])
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->put(route('superadmin.plan.trial.convert', $this->companyA), ['reason' => 'no'])
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->put(route('superadmin.suspend', $this->companyA), ['reason' => 'no'])
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->put(route('superadmin.unsuspend', $this->companyA), ['reason' => 'no'])
            ->assertForbidden();

        $this->actingAs($this->adminA)
            ->get(route('superadmin.offboard.export', $this->companyA))
            ->assertForbidden();
    }

    public function test_one_step_provisioning_creates_company_profile_admin_plan_theme_and_audit(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->post(route('superadmin.companies.provision'), [
                'name' => 'Kaveri Spinning Mills',
                'code' => 'KAVERI',
                'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
                'admin_name' => 'Karthik M',
                'admin_email' => 'karthik@kaverimills.test',
                'plan_id' => $this->plan->id,
                'trial_days' => 14,
                'theme_preset' => 'soft',
                'reason' => 'New mill contract signed',
            ]);

        $company = Company::query()->where('code', 'KAVERI')->firstOrFail();
        $response->assertRedirect(route('superadmin.studio.show', $company));

        $this->assertDatabaseHas('x_business_profiles', [
            'company_id' => $company->id,
            'business_mode' => XBusinessProfile::MODE_STANDARD_MILL,
            'operational_status' => XBusinessProfile::STATUS_ACTIVE,
        ]);

        $admin = User::query()->where('email', 'karthik@kaverimills.test')->firstOrFail();
        $this->assertSame($company->id, $admin->company_id);
        $this->assertTrue((bool) $admin->must_change_password);
        $this->assertTrue($admin->hasRole('admin'));

        $this->assertDatabaseHas('x_company_plans', [
            'company_id' => $company->id,
            'plan_id' => $this->plan->id,
        ]);

        $this->assertDatabaseHas('x_ui_themes', [
            'company_id' => $company->id,
            'theme_preset' => 'soft',
        ]);

        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $company->id,
            'control_area' => CompanyProvisionService::CONTROL_AREA,
            'action' => 'provisioned',
            'reason' => 'New mill contract signed',
        ]);
    }

    public function test_provisioning_rolls_back_completely_on_failure_and_refuses_duplicates_or_blank_reason(): void
    {
        $service = app(CompanyProvisionService::class);
        $initialCompanyCount = Company::query()->count();

        // Duplicate company name refused
        try {
            $service->provision([
                'name' => 'Alpha Mill',
                'admin_name' => 'X',
                'admin_email' => 'unique@mill.test',
            ], $this->superAdmin, 'Duplicate test');
            $this->fail('Expected duplicate company name exception.');
        } catch (SuperAdminException $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }

        // Blank reason refused
        try {
            $service->provision([
                'name' => 'Brand New Mill',
                'admin_name' => 'X',
                'admin_email' => 'unique2@mill.test',
            ], $this->superAdmin, '   ');
            $this->fail('Expected blank reason exception.');
        } catch (SuperAdminException $e) {
            $this->assertStringContainsString('reason', strtolower($e->getMessage()));
        }

        // Duplicate admin email rolls back and leaves zero orphan rows
        try {
            $service->provision([
                'name' => 'Rollback Mill',
                'admin_name' => 'Dup Admin',
                'admin_email' => 'admin@alphamill.test',
            ], $this->superAdmin, 'Should fail cleanly');
            $this->fail('Expected duplicate email exception.');
        } catch (SuperAdminException $e) {
            $this->assertStringContainsString('already in use', $e->getMessage());
        }

        $this->assertSame($initialCompanyCount, Company::query()->count());
        $this->assertDatabaseMissing('companies', ['name' => 'Rollback Mill']);
    }

    public function test_trial_extend_and_convert_lifecycle(): void
    {
        $planService = app(CompanyPlanService::class);
        $initialEnd = now()->addDays(10)->startOfSecond();

        $planService->assign($this->companyA, [
            'plan_id' => $this->plan->id,
            'started_at' => now(),
            'trial_ends_at' => $initialEnd,
        ], $this->superAdmin, 'Start 10-day trial');

        // Extend forward by 14 days
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.plan.trial.extend', $this->companyA), [
                'days' => 14,
                'reason' => 'Customer requested extra evaluation time',
            ])
            ->assertRedirect();

        $extended = XCompanyPlan::query()->where('company_id', $this->companyA->id)->firstOrFail();
        $this->assertTrue($extended->trial_ends_at->greaterThan($initialEnd));
        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->companyA->id,
            'control_area' => 'plan',
            'action' => 'trial_extended',
        ]);

        // Convert active trial to paid start
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.plan.trial.convert', $this->companyA), [
                'reason' => 'Paid invoice received',
            ])
            ->assertRedirect();

        $converted = XCompanyPlan::query()->where('company_id', $this->companyA->id)->firstOrFail();
        $this->assertNull($converted->trial_ends_at);
        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->companyA->id,
            'control_area' => 'plan',
            'action' => 'trial_converted',
        ]);

        // Expired trial refuses convert
        $planService->assign($this->companyB, [
            'plan_id' => $this->plan->id,
            'started_at' => now()->subDays(20),
            'trial_ends_at' => now()->subDays(2),
        ], $this->superAdmin, 'Expired trial fixture');

        try {
            $planService->convertTrial($this->companyB, $this->superAdmin, 'Cannot convert expired');
            $this->fail('Expected expired trial refusal.');
        } catch (SuperAdminException $e) {
            $this->assertStringContainsString('expired', strtolower($e->getMessage()));
        }
    }

    public function test_suspension_blocks_login_writes_and_impersonation_and_unsuspend_restores(): void
    {
        // Suspend Company A
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.suspend', $this->companyA), [
                'reason' => 'Non-payment suspension',
            ])
            ->assertRedirect();

        $this->companyA->refresh();
        $this->assertNotNull($this->companyA->suspended_at);
        $this->assertSame('Non-payment suspension', $this->companyA->suspended_reason);
        $this->assertDatabaseHas('x_business_profiles', [
            'company_id' => $this->companyA->id,
            'operational_status' => XBusinessProfile::STATUS_SUSPENDED,
        ]);
        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->companyA->id,
            'control_area' => CompanyLifecycleService::CONTROL_AREA,
            'action' => 'suspended',
        ]);

        // 1. Login refused
        $loginResponse = $this->post('/login', [
            'email' => 'admin@alphamill.test',
            'password' => 'SecretPass#2026',
        ]);
        $loginResponse->assertSessionHasErrors('email');
        $this->assertGuest();

        // 2. Writes & protected routes refused through EnforceTenantControls
        $this->actingAs($this->adminA)
            ->post(route('masters.products.store'), ['name' => 'Blocked Yarn'])
            ->assertForbidden();

        // 3. Impersonation refused on suspended company
        try {
            app(ImpersonationService::class)->start($this->companyA, $this->adminA, $this->superAdmin, 'Should fail');
            $this->fail('Expected impersonation refusal for suspended company.');
        } catch (SuperAdminException $e) {
            $this->assertStringContainsString('suspended', strtolower($e->getMessage()));
        }

        // Unsuspend Company A
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.unsuspend', $this->companyA), [
                'reason' => 'Account settled',
            ])
            ->assertRedirect();

        $this->companyA->refresh();
        $this->assertNull($this->companyA->suspended_at);
        $this->assertNull($this->companyA->suspended_reason);
        $this->assertDatabaseHas('x_business_profiles', [
            'company_id' => $this->companyA->id,
            'operational_status' => XBusinessProfile::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->companyA->id,
            'control_area' => CompanyLifecycleService::CONTROL_AREA,
            'action' => 'resumed',
        ]);
    }

    public function test_offboarding_export_streams_manifest_and_scoped_tables_without_secrets(): void
    {
        XCompanyConnection::create([
            'company_id' => $this->companyA->id,
            'connection_name' => 'company_'.$this->companyA->id,
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'secret_db',
            'username' => 'secret_user',
            'password' => 'top-secret-db-pass',
            'is_active' => false,
            'updated_by' => $this->superAdmin->id,
        ]);

        DB::table('sessions')->insert([
            'id' => 'sess_export_test',
            'user_id' => $this->adminA->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => base64_encode('secret-session-payload'),
            'last_activity' => time(),
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('superadmin.offboard.export', $this->companyA));

        $response->assertOk();
        $disposition = (string) $response->headers->get('content-disposition');
        $this->assertStringContainsString("company-{$this->companyA->id}-offboard-", $disposition);

        $json = $response->streamedContent();
        $bundle = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($this->companyA->id, $bundle['manifest']['company_id']);
        $this->assertSame('Alpha Mill', $bundle['manifest']['company_name']);
        $this->assertArrayHasKey('companies', $bundle['tables']);
        $this->assertArrayHasKey('users', $bundle['tables']);

        // Secrets & session tables completely absent
        $this->assertArrayNotHasKey('sessions', $bundle['tables']);
        $this->assertArrayNotHasKey('x_company_connections', $bundle['tables']);
        $this->assertArrayNotHasKey('password', $bundle['tables']['users'][0]);
        $this->assertArrayNotHasKey('remember_token', $bundle['tables']['users'][0]);
        $this->assertStringNotContainsString('top-secret-db-pass', $json);
        $this->assertStringNotContainsString('secret-session-payload', $json);

        // Nothing deleted & audit row written
        $this->assertDatabaseHas('companies', ['id' => $this->companyA->id]);
        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->companyA->id,
            'control_area' => CompanyOffboardService::CONTROL_AREA,
            'action' => 'exported',
        ]);
    }
}
