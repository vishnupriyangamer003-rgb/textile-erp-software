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

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Customer;
use App\Models\SuperAdmin\XBusinessProfile;
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XImpersonation;
use App\Models\User;
use App\Support\SuperAdmin\ImpersonationService;
use App\Support\SuperAdmin\SuperAdminControlService;
use App\Support\SuperAdmin\SuperAdminException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PLAN Phase 27 — Super-Admin "Login As" (impersonation) with safety rails.
 *
 * A Super-Admin can open any company login, work as that person, and always
 * come back: one open row per visit in `x_impersonations`, a permanent banner
 * with a one-click leave, and TWO audit trails — `x_control_audits`
 * (`control_area = 'impersonation'`) for the visit itself, plus every business
 * `audit_logs` row still attributed to the REAL actor with an `acting_as`
 * context.
 *
 * The rails are the point of the phase: never a Super-Admin target, never
 * across companies, never into a suspended company, never a blocked login,
 * never without `EnsureSuperAdmin` — and the visit grants identity, never
 * privilege (`crudEnabled()` / `EnforceTenantControls` keep applying).
 */
class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private Company $companyA;

    private Company $companyB;

    private User $superAdmin;

    private User $adminA;

    private User $clerkA;

    private User $userB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->companyA = Company::create(['code' => 'IMPA', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'IMPB', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->clerkA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->clerkA->assignRole('operator');

        $this->userB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->userB->assignRole('admin');
    }

    // ------------------------------------------------------------- 27.1 schema

    public function test_schema_is_additive_and_only_a_super_admin_may_open_a_visit(): void
    {
        $this->assertTrue(
            Schema::connection(config('superadmin.connection'))->hasTable('x_impersonations')
        );
        $this->assertTrue(Schema::hasColumn('audit_logs', 'acting_as'));

        // Guest → redirected.
        $this->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'gate'])
            ->assertRedirect('/login');

        // Every company role → 403 (EnsureSuperAdmin, before any validation).
        foreach ([$this->adminA, $this->clerkA, $this->userB] as $companyUser) {
            $this->actingAs($companyUser)
                ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'gate'])
                ->assertForbidden();
        }

        $this->assertSame(0, XImpersonation::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'impersonation')->count());
    }

    // --------------------------------------------------------------- 27.2 start

    public function test_login_as_opens_the_visit_swaps_identity_and_audits_the_start(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), [
                'reason' => 'Checking what the clerk can reach',
            ])
            ->assertRedirect(route('dashboard'));

        $row = XImpersonation::query()->firstOrFail();
        $this->assertSame($this->superAdmin->id, $row->actor_id);
        $this->assertSame($this->clerkA->id, $row->impersonated_user_id);
        $this->assertSame($this->companyA->id, $row->company_id);
        $this->assertNull($row->ended_at);
        $this->assertNotNull($row->started_at);

        // The session identity really is the target, in the target's company.
        $this->assertSame($this->clerkA->id, (int) Auth::id());
        $this->assertTrue(impersonating());
        $this->assertSame($this->companyA->id, (int) session('current_company_id'));

        $context = session(ImpersonationService::SESSION_KEY);
        $this->assertSame($this->superAdmin->id, $context['actor_id']);
        $this->assertSame($this->clerkA->id, $context['target_id']);
        $this->assertSame('operator', $context['role']);

        $started = XControlAudit::query()
            ->where('control_area', 'impersonation')
            ->where('action', 'impersonation.started')
            ->firstOrFail();

        $this->assertSame($this->superAdmin->id, $started->actor_id);
        $this->assertSame($this->companyA->id, $started->company_id);
        $this->assertSame('Checking what the clerk can reach', $started->reason);
        $this->assertSame($this->clerkA->id, $started->after_state['impersonated_user_id']);
        $this->assertNull($started->after_state['ended_at']);
    }

    public function test_the_banner_and_the_leave_button_are_on_every_screen_while_visiting(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Reviewing the clerk'])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Login As view')
            ->assertSee($this->clerkA->name)
            ->assertSee('Leave and return to the console')
            ->assertSee(route('impersonation.leave'), false);
    }

    public function test_the_super_admin_console_is_denied_while_a_visit_is_open(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Peeking inside'])
            ->assertRedirect(route('dashboard'));

        // The console is only reachable from your own session — every
        // superadmin.* route, not just the index, is refused with a reason.
        $this->get(route('superadmin.index'))
            ->assertForbidden()
            ->assertSee('leave the Login As view');

        $this->get(route('superadmin.users.index', $this->companyA))->assertForbidden();

        // …and the banner is still up, so the operator is never lost.
        $this->get(route('dashboard'))->assertOk()->assertSee('Login As view');
    }

    // ---------------------------------------------------------------- 27.2 leave

    public function test_leaving_restores_the_real_identity_closes_the_row_and_audits_the_end(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Quick look'])
            ->assertRedirect(route('dashboard'));

        $this->post(route('impersonation.leave'), ['reason' => 'Finished the review'])
            ->assertRedirect(route('superadmin.index'));

        $row = XImpersonation::query()->firstOrFail();
        $this->assertNotNull($row->ended_at);
        $this->assertSame('Finished the review', $row->end_reason);

        $this->assertSame($this->superAdmin->id, (int) Auth::id());
        $this->assertFalse(impersonating());
        $this->assertNull(session(ImpersonationService::SESSION_KEY));

        $actions = XControlAudit::query()
            ->where('control_area', 'impersonation')
            ->orderBy('id')
            ->pluck('action')
            ->all();
        $this->assertSame(['impersonation.started', 'impersonation.ended'], $actions);

        $ended = XControlAudit::query()
            ->where('control_area', 'impersonation')
            ->where('action', 'impersonation.ended')
            ->firstOrFail();
        $this->assertSame($this->superAdmin->id, $ended->actor_id);
        $this->assertSame('Finished the review', $ended->reason);

        // Back in the console, and the banner is gone for good.
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Login As view');
    }

    public function test_a_blank_reason_is_refused_over_http_and_by_the_service(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => '   '])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, XImpersonation::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'impersonation')->count());

        $this->expectException(SuperAdminException::class);
        $this->expectExceptionMessage('A change reason is required');

        // fresh(): the factory's in-memory model has no `is_active` attribute
        // (it came from the column default), exactly as route binding would
        // hand the service a fully-loaded row over HTTP.
        app(ImpersonationService::class)->start(
            $this->companyA,
            $this->clerkA->fresh(),
            $this->superAdmin,
            '   ',
        );
    }

    public function test_signing_out_while_visiting_closes_the_row(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Before lunch'])
            ->assertRedirect(route('dashboard'));

        $this->post('/logout');

        $row = XImpersonation::query()->firstOrFail();
        $this->assertNotNull($row->ended_at);
        $this->assertSame(ImpersonationService::LOGOUT_REASON, $row->end_reason);

        $this->assertTrue(
            XControlAudit::query()
                ->where('control_area', 'impersonation')
                ->where('action', 'impersonation.ended')
                ->exists()
        );
        $this->assertNull(session(ImpersonationService::SESSION_KEY));
    }

    public function test_one_open_row_per_session_a_new_visit_closes_a_stale_one(): void
    {
        // A visit that was abandoned (expired session, closed tab) still looks
        // live in the table — starting again must close it, never stack it.
        $stale = XImpersonation::query()->create([
            'company_id' => $this->companyA->id,
            'actor_id' => $this->superAdmin->id,
            'impersonated_user_id' => $this->adminA->id,
            'started_at' => now()->subHour(),
            'ended_at' => null,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Second visit'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(1, XImpersonation::query()->whereNull('ended_at')->count());

        $stale->refresh();
        $this->assertNotNull($stale->ended_at);
        $this->assertSame(ImpersonationService::REPLACED_REASON, $stale->end_reason);
        $this->assertSame($this->clerkA->id, (int) Auth::id());
    }

    // ----------------------------------------------------------------- 27.3 rails

    public function test_the_rails_refuse_a_super_admin_a_cross_company_a_suspended_company_and_a_blocked_login(): void
    {
        // (a) Never another Super-Admin.
        $otherSuper = User::factory()->create(['company_id' => $this->companyA->id]);
        $otherSuper->assignRole('super-admin');

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $otherSuper]), ['reason' => 'Trying a peer'])
            ->assertSessionHasErrors('impersonation');
        $this->assertStringContainsString(
            'not another Super-Admin',
            (string) session('errors')->first('impersonation')
        );

        // (b) Never across a company boundary — 403, no message to fish with.
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->userB]), ['reason' => 'Crossing over'])
            ->assertForbidden();

        // (c) Never into a suspended company.
        app(SuperAdminControlService::class)->updateBusinessProfile(
            $this->companyA,
            ['operational_status' => XBusinessProfile::STATUS_SUSPENDED],
            $this->superAdmin,
            'Suspension for the impersonation test',
        );

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Into a frozen account'])
            ->assertSessionHasErrors('impersonation');
        $this->assertStringContainsString(
            'suspended',
            (string) session('errors')->first('impersonation')
        );

        // (d) Never a blocked login.
        app(SuperAdminControlService::class)->updateBusinessProfile(
            $this->companyA,
            ['operational_status' => XBusinessProfile::STATUS_ACTIVE],
            $this->superAdmin,
            'Suspension lifted for the impersonation test',
        );
        $this->clerkA->is_active = false;
        $this->clerkA->save();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Into a blocked login'])
            ->assertSessionHasErrors('impersonation');
        $this->assertStringContainsString(
            'blocked',
            (string) session('errors')->first('impersonation')
        );

        // Not one visit opened, not one audit written.
        $this->assertSame(0, XImpersonation::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'impersonation')->count());
        $this->assertSame($this->superAdmin->id, (int) Auth::id());
    }

    public function test_impersonation_grants_identity_but_never_privilege(): void
    {
        app(SuperAdminControlService::class)->updateBusinessProfile(
            $this->companyA,
            ['allow_crud' => false],
            $this->superAdmin,
            'Display-only for the impersonation test',
        );

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Display-only check'])
            ->assertRedirect(route('dashboard'));

        // Reads still work and the switch is evaluated for the TARGET's scope.
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Display-only mode:');

        // …and the write gate still applies to the visitor, who is a clerk here.
        $this->post('/inventory/godowns', ['code' => 'NOPE', 'name' => 'Nope'])->assertForbidden();

        // Leaving always works, whatever the company state.
        $this->post(route('impersonation.leave'), ['reason' => 'Done with display-only'])
            ->assertRedirect(route('superadmin.index'));
        $this->assertNotNull(XImpersonation::query()->firstOrFail()->ended_at);
    }

    public function test_a_frozen_company_can_never_trap_the_visitor_inside(): void
    {
        app(SuperAdminControlService::class)->updateBusinessProfile(
            $this->companyA,
            ['operational_status' => XBusinessProfile::STATUS_READ_ONLY_FREEZE],
            $this->superAdmin,
            'Freezing for the impersonation test',
        );

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Into a frozen company'])
            ->assertRedirect(route('dashboard'));

        // A write is refused while frozen — the visit buys no way around it…
        $this->post('/inventory/godowns', ['code' => 'FRZ', 'name' => 'Frozen'])->assertForbidden();

        // …but leaving is session navigation, never a company write.
        $this->post(route('impersonation.leave'), ['reason' => 'Escaped the freeze'])
            ->assertRedirect(route('superadmin.index'));

        $this->assertSame($this->superAdmin->id, (int) Auth::id());
        $this->assertNotNull(XImpersonation::query()->firstOrFail()->ended_at);
    }

    public function test_a_forced_password_change_never_hijacks_the_visit(): void
    {
        $this->clerkA->must_change_password = true;
        $this->clerkA->save();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'New hire with a forced change'])
            ->assertRedirect(route('dashboard'));

        // Without the Phase 27.3 skip this would bounce to password.force —
        // the visitor must not be pushed into the target's credentials.
        $this->get(route('dashboard'))->assertOk()->assertSee('Login As view');
        $this->assertTrue(impersonating());

        $this->post(route('impersonation.leave'), ['reason' => 'Left the forced-change login'])
            ->assertRedirect(route('superadmin.index'));
    }

    // ---------------------------------------------------------------- 27.4 audit

    public function test_business_audit_rows_name_the_real_actor_with_an_acting_as_context(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Reproducing a report'])
            ->assertRedirect(route('dashboard'));

        $customer = Customer::create([
            'company_id' => $this->companyA->id,
            'code' => 'IMP-CUST-1',
            'name' => 'Impersonated Customer',
        ]);

        $log = AuditLog::query()
            ->where('auditable_type', 'customer')
            ->where('auditable_id', $customer->id)
            ->firstOrFail();

        // The REAL Super-Admin is the author; the login being viewed is context.
        $this->assertSame($this->superAdmin->id, $log->user_id);
        $this->assertSame($this->clerkA->id, $log->acting_as['id']);
        $this->assertSame($this->clerkA->email, $log->acting_as['email']);
        $this->assertSame('operator', $log->acting_as['role']);
        $this->assertSame($this->companyA->id, $log->company_id);

        // The visit itself is on the Super-Admin trail, never on audit_logs.
        $this->assertSame(
            0,
            AuditLog::query()->where('action', 'impersonation.started')->count()
        );
        $this->assertSame(
            1,
            XControlAudit::query()
                ->where('control_area', 'impersonation')
                ->where('action', 'impersonation.started')
                ->count()
        );
    }

    public function test_business_audit_rows_written_after_leaving_are_attributed_normally(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.login-as', [$this->companyA, $this->clerkA]), ['reason' => 'Normal work'])
            ->assertRedirect(route('dashboard'));

        $this->post(route('impersonation.leave'), ['reason' => 'Back to normal'])->assertRedirect(route('superadmin.index'));

        $customer = Customer::create([
            'company_id' => $this->companyA->id,
            'code' => 'IMP-CUST-2',
            'name' => 'Post-Visit Customer',
        ]);

        $log = AuditLog::query()
            ->where('auditable_type', 'customer')
            ->where('auditable_id', $customer->id)
            ->firstOrFail();

        $this->assertSame($this->superAdmin->id, $log->user_id);
        $this->assertNull($log->acting_as);
    }
}
