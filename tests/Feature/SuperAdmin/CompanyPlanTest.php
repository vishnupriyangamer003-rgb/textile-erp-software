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
use App\Models\Product;
use App\Models\ProductType;
use App\Models\SuperAdmin\XCompanyPlan;
use App\Models\SuperAdmin\XSubscriptionPlan;
use App\Models\SuperAdmin\XUsageCounter;
use App\Models\User;
use App\Support\SuperAdmin\CompanyPlanService;
use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminControlService;
use App\Support\SuperAdmin\SuperAdminException;
use App\Support\SuperAdmin\UsageMeterService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PLAN Phase 28 — Plans, Feature Bundles & Usage Metering.
 *
 * A plan is a BUNDLE of modules and quotas that Super-Admin assigns to one
 * company; a manual kill-switch or quota always wins over the plan and is
 * flagged; trials count down and then land on the existing read-only-freeze
 * status; usage counters are advisory and warn at 80% before the existing
 * quota guard refuses at 100%.
 */
class CompanyPlanTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $adminA;

    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'PLNA', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'PLNB', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->adminB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->adminB->assignRole('admin');
    }

    private function makeProduct(string $code): Product
    {
        $type = ProductType::query()->firstOrCreate(
            ['company_id' => $this->companyA->id, 'code' => 'FAB'],
            ['name' => 'Fabric', 'is_active' => true],
        );

        return Product::create([
            'company_id' => $this->companyA->id,
            'product_type_id' => $type->id,
            'name' => 'Product '.$code,
            'code' => $code,
            'is_active' => true,
        ]);
    }

    private function makePlan(string $code = 'STANDARD', array $bundle = ['sales' => true, 'purchase' => false], array $limits = ['max_users' => 10]): XSubscriptionPlan
    {
        return app(CompanyPlanService::class)->savePlan([
            'code' => $code,
            'name' => ucfirst(strtolower($code)),
            'description' => 'Test plan',
            'module_bundle' => $bundle,
            'limits' => $limits,
        ], $this->superAdmin);
    }

    // ------------------------------------------------------------- 28.1 schema

    public function test_the_plan_tables_exist_and_defaults_apply_without_rows(): void
    {
        foreach (['x_subscription_plans', 'x_company_plans', 'x_usage_counters'] as $table) {
            $this->assertTrue(Schema::connection(config('superadmin.connection'))->hasTable($table), $table);
        }

        $resolver = app(SuperAdminControlResolver::class);
        $controls = $resolver->forCompany($this->companyA->id);

        $this->assertNull($controls['plan']['code']);
        $this->assertFalse($controls['plan']['is_trial']);
        $this->assertSame([], $controls['manual_overrides']['modules']);
        $this->assertSame([], $controls['manual_overrides']['limits']);

        $summary = $resolver->plan($this->companyA->id);
        $this->assertNull($summary['plan']['code']);
        $this->assertNull($summary['trial_ends_at']);
        $this->assertSame([], $summary['over_limit']);

        // No plan row created by reading.
        $this->assertSame(0, XCompanyPlan::query()->count());
    }

    // ------------------------------------------------------- 28.4 gate & reason

    public function test_only_a_super_admin_may_assign_a_plan_and_a_blank_reason_is_refused(): void
    {
        $plan = $this->makePlan();

        $payload = ['plan_id' => $plan->id, 'reason' => 'Move to Standard'];

        $this->actingAs($this->adminA)
            ->put(route('superadmin.plan.update', $this->companyA), $payload)
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.plan.update', $this->companyA), ['plan_id' => $plan->id, 'reason' => ''])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, XCompanyPlan::query()->count());

        $this->actingAs($this->adminA)
            ->post(route('superadmin.plans.store'), ['code' => 'X', 'name' => 'X'])
            ->assertForbidden();

        $this->expectException(SuperAdminException::class);
        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, '   ');
    }

    // ------------------------------------------------------ 28.1 plan catalogue

    public function test_defining_a_plan_drops_unknown_keys_and_uppercases_the_code(): void
    {
        $plan = app(CompanyPlanService::class)->savePlan([
            'code' => ' basic ',
            'name' => 'Basic',
            'module_bundle' => ['sales' => true, 'purchase' => false, 'not_a_module' => true],
            'limits' => ['max_users' => 5, 'max_products' => 100, 'not_a_limit' => 99],
        ], $this->superAdmin);

        $this->assertSame('BASIC', $plan->code);
        // Canonical MODULE_KEYS order, unknown keys dropped.
        $this->assertSame(['purchase' => false, 'sales' => true], $plan->bundle());
        $this->assertSame(['max_users' => 5, 'max_products' => 100], $plan->quotaLimits());

        // The same code updates the plan instead of creating a duplicate.
        app(CompanyPlanService::class)->savePlan([
            'code' => 'BASIC',
            'name' => 'Basic v2',
            'module_bundle' => ['sales' => true],
            'limits' => [],
        ], $this->superAdmin);

        $this->assertSame(1, XSubscriptionPlan::query()->count());
        $this->assertSame('Basic v2', $plan->fresh()->name);
        $this->assertSame(['sales' => true], $plan->fresh()->bundle());

        // HTTP path renders a second, independent plan.
        $this->actingAs($this->superAdmin)->post(route('superadmin.plans.store'), [
            'code' => 'pro',
            'name' => 'Pro',
            'module_bundle' => ['sales', 'purchase'],
            'limits' => ['max_users' => 25],
        ])->assertRedirect();

        $this->assertSame(2, XSubscriptionPlan::query()->count());
        $pro = XSubscriptionPlan::query()->where('code', 'PRO')->first()->bundle();
        $this->assertTrue($pro['purchase']);
        $this->assertTrue($pro['sales']);
        $this->assertFalse($pro['quality']);
    }

    // ------------------------------------------------------ 28.3 plan application

    public function test_assigning_a_plan_enables_its_bundle_applies_limits_and_is_audited(): void
    {
        $plan = $this->makePlan('STANDARD', [
            'sales' => true,
            'purchase' => false,
            'quality' => true,
        ], [
            'max_users' => 3,
            'max_products' => 40,
        ]);

        $this->actingAs($this->superAdmin)->put(route('superadmin.plan.update', $this->companyA), [
            'plan_id' => $plan->id,
            'started_at' => '2026-12-01',
            'notes' => 'Annual contract',
            'reason' => 'Move to Standard',
        ])->assertRedirect();

        $row = XCompanyPlan::query()->where('company_id', $this->companyA->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($plan->id, $row->plan_id);
        $this->assertSame('Annual contract', $row->notes);

        $controls = app(SuperAdminControlResolver::class)->forCompany($this->companyA->id);
        $this->assertSame('STANDARD', $controls['plan']['code']);
        $this->assertTrue($controls['modules']['sales']['is_enabled']);
        $this->assertFalse($controls['modules']['purchase']['is_enabled']);
        $this->assertSame('plan', $controls['modules']['purchase']['source']);
        $this->assertTrue($controls['modules']['quality']['is_enabled']);
        $this->assertSame(3, $controls['limits']['max_users']);
        $this->assertSame(40, $controls['limits']['max_products']);

        $this->assertDatabaseHas('x_control_audits', [
            'company_id' => $this->companyA->id,
            'control_area' => 'plan',
            'action' => 'plan.assigned',
            'reason' => 'Move to Standard',
        ]);

        // The plan module really gates its routes.
        $this->actingAs($this->adminA)->get('/purchase/orders')->assertForbidden();
        $this->actingAs($this->adminA)->get('/sales/orders')->assertOk();

        // The card renders plan 8 with the assigned plan and usage panel.
        $this->actingAs($this->superAdmin)->get(route('superadmin.show', $this->companyA))
            ->assertOk()
            ->assertSee('8. Plan, Trial & Usage')
            ->assertSee('STANDARD')
            ->assertSee('Usage this period');
    }

    public function test_manual_controls_always_win_over_a_plan_and_are_flagged(): void
    {
        $plan = $this->makePlan('ENTERPRISE', ['sales' => true, 'purchase' => true], ['max_users' => 50]);

        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, 'Assign');
        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, 'Re-assign');

        // A deliberate kill-switch and a tighter manual quota.
        app(SuperAdminControlService::class)->updateModuleToggles(
            $this->companyA,
            ['sales' => ['is_enabled' => false, 'disabled_reason' => 'Paused for audit']],
            $this->superAdmin,
            'Pause sales',
        );
        app(SuperAdminControlService::class)->updateTenantLimits(
            $this->companyA,
            ['max_users' => 2],
            $this->superAdmin,
            'Tighten seats',
        );

        $controls = app(SuperAdminControlResolver::class)->forCompany($this->companyA->id);

        $this->assertFalse($controls['modules']['sales']['is_enabled']);
        $this->assertSame('Paused for audit', $controls['modules']['sales']['disabled_reason']);
        $this->assertSame(2, $controls['limits']['max_users']);
        $this->assertContains('sales', $controls['manual_overrides']['modules']);
        $this->assertContains('max_users', $controls['manual_overrides']['limits']);

        // Re-applying the SAME plan never clobbers the manual choice.
        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, 'Re-apply');

        $again = app(SuperAdminControlResolver::class)->forCompany($this->companyA->id);
        $this->assertFalse($again['modules']['sales']['is_enabled']);
        $this->assertSame(2, $again['limits']['max_users']);

        // …and the screen says so in plain words.
        $this->actingAs($this->superAdmin)->get(route('superadmin.show', $this->companyA))
            ->assertOk()
            ->assertSee('Manual override wins');
    }

    public function test_an_inactive_plan_cannot_be_assigned(): void
    {
        $plan = $this->makePlan();
        $plan->forceFill(['is_active' => false])->save();

        $this->expectException(SuperAdminException::class);
        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, 'Try inactive');
    }

    // ------------------------------------------------------------- 28.3 trials

    public function test_trial_counts_down_and_expiry_freezes_writes_via_the_existing_status(): void
    {
        $plan = $this->makePlan();

        app(CompanyPlanService::class)->assign($this->companyA, [
            'plan_id' => $plan->id,
            'started_at' => now()->subDay(),
            'trial_ends_at' => now()->addDays(5),
        ], $this->superAdmin, 'Start trial');

        $resolver = app(SuperAdminControlResolver::class);
        $summary = $resolver->plan($this->companyA->id);

        $this->assertTrue($summary['is_trial']);
        $this->assertSame(5, $summary['days_left']);
        $this->assertSame('active', $resolver->forCompany($this->companyA->id)['operational_status']);

        // Move the trial into the past — the existing freeze status applies.
        app(CompanyPlanService::class)->assign($this->companyA, [
            'plan_id' => $plan->id,
            'started_at' => now()->subDays(10),
            'trial_ends_at' => now()->subDays(2),
        ], $this->superAdmin, 'Expire trial');

        $controls = $resolver->forCompany($this->companyA->id);
        $this->assertTrue($controls['plan']['trial_expired']);
        $this->assertSame('read_only_freeze', $controls['operational_status']);

        $this->actingAs($this->adminA)->get('/dashboard')->assertOk();
        $this->actingAs($this->adminA)->post('/masters/products', [])->assertForbidden();
    }

    // ------------------------------------------------------------ 28.2 metering

    public function test_usage_counters_increment_at_the_user_create_call_site(): void
    {
        app(CompanyUserControlService::class)->create($this->companyA, [
            'name' => 'Metered Clerk',
            'email' => 'metered@alpha.test',
            'role' => 'operator',
            'password' => 'Secret1234!',
        ], $this->superAdmin, 'Add clerk');

        $meter = app(UsageMeterService::class);

        $this->assertSame(3, $meter->current($this->companyA->id, UsageMeterService::METRIC_USERS));

        $this->assertDatabaseHas('x_usage_counters', [
            'company_id' => $this->companyA->id,
            'metric' => UsageMeterService::METRIC_USERS,
            'period' => 'total',
        ]);

        // Daily/monthly periods roll over by period string, not by deleting.
        $meter->increment($this->companyA->id, UsageMeterService::METRIC_ORDERS_TODAY);
        $meter->increment($this->companyA->id, UsageMeterService::METRIC_EXPORTS_MONTH);

        $this->assertSame(1, (int) XUsageCounter::query()
            ->where('metric', UsageMeterService::METRIC_ORDERS_TODAY)
            ->where('period', now()->format('Y-m-d'))
            ->value('value'));
        $this->assertSame(1, (int) XUsageCounter::query()
            ->where('metric', UsageMeterService::METRIC_EXPORTS_MONTH)
            ->where('period', now()->format('Y-m'))
            ->value('value'));

        // Company B's meter counts only its own user (adminB).
        $this->assertSame(1, $meter->current($this->companyB->id, UsageMeterService::METRIC_USERS));
    }

    public function test_usage_warns_at_80_percent_and_the_existing_guard_refuses_at_100(): void
    {
        $meter = app(UsageMeterService::class);

        $meter->increment($this->companyA->id, UsageMeterService::METRIC_ATTACHMENTS_MB, 8);

        $warning = $meter->snapshot($this->companyA->id, ['max_attachment_mb' => 10]);
        $this->assertSame(8, $warning['attachments_mb']['used']);
        $this->assertSame('warning', $warning['attachments_mb']['state']);
        $this->assertSame(80.0, $warning['attachments_mb']['percent']);

        // Two more MB reach 100% — the panel shows the hard state.
        $meter->increment($this->companyA->id, UsageMeterService::METRIC_ATTACHMENTS_MB, 2);
        $blocked = $meter->snapshot($this->companyA->id, ['max_attachment_mb' => 10]);
        $this->assertSame('blocked', $blocked['attachments_mb']['state']);

        // A plan quota drives the same panel, and the real gate is unchanged.
        $plan = $this->makePlan('SMALL', [], ['max_products' => 2]);
        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, 'Small plan');

        $this->makeProduct('ONE');
        $this->makeProduct('TWO');

        $resolver = app(SuperAdminControlResolver::class);
        $fromPlan = $meter->snapshot($this->companyA->id, $resolver->forCompany($this->companyA->id)['limits']);
        $this->assertSame('blocked', $fromPlan['products']['state']);
        $this->assertContains('products', $resolver->plan($this->companyA->id)['over_limit']);

        // The hard refusal is still the existing quota guard's friendly message.
        $this->expectException(SuperAdminException::class);
        $this->expectExceptionMessage('Plan limit reached');
        $resolver->assertWithinQuota($this->companyA->id, 'max_products', 2, 'product');
    }

    // ------------------------------------------------------------ isolation

    public function test_a_plan_assigned_to_one_company_never_leaks_to_another(): void
    {
        $plan = $this->makePlan('LEAN', ['sales' => false], ['max_users' => 1]);

        app(CompanyPlanService::class)->assign($this->companyA, ['plan_id' => $plan->id], $this->superAdmin, 'A only');

        $this->assertNull(XCompanyPlan::query()->where('company_id', $this->companyB->id)->first());

        $b = app(SuperAdminControlResolver::class)->forCompany($this->companyB->id);
        $this->assertNull($b['plan']['code']);
        $this->assertTrue($b['modules']['sales']['is_enabled']);
        $this->assertNull($b['limits']['max_users']);

        $this->actingAs($this->adminB)
            ->put(route('superadmin.plan.update', $this->companyB), [
                'plan_id' => $plan->id,
                'reason' => 'Nope',
            ])
            ->assertForbidden();
    }
}
