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
use App\Models\SuperAdmin\XControlAudit;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use App\Support\SuperAdmin\CompanyUserControlService;
use App\Support\SuperAdmin\SuperAdminException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PLAN Phase 25 — Company Login Detail Control Center.
 *
 * Super-Admin can finally see and operate a company's logins: create, edit,
 * reset a password, change a role, block/unblock, revoke sessions and force a
 * password change — every action reason-stamped into `x_control_audits` with
 * `control_area = 'login'`, never leaking a plaintext password and never
 * reaching across a company boundary.
 */
class CompanyUserControlTest extends TestCase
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

        $this->companyA = Company::create(['code' => 'LOGA', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'LOGB', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->clerkA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->clerkA->assignRole('operator');

        $this->userB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->userB->assignRole('admin');
    }

    // ------------------------------------------------------------- 25.1 schema

    public function test_schema_is_additive_and_only_super_admin_reaches_the_login_center(): void
    {
        foreach (['last_login_at', 'must_change_password', 'is_active', 'password_changed_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('users', $column), "users.{$column} is missing");
        }

        $this->assertTrue(
            Schema::connection(config('superadmin.connection'))->hasTable('x_user_controls')
        );

        // Guest → redirected.
        $this->get(route('superadmin.users.index', $this->companyA))->assertRedirect('/login');

        // Every company role → 403 (EnsureSuperAdmin, before any validation).
        foreach ([$this->adminA, $this->clerkA, $this->userB] as $companyUser) {
            $this->actingAs($companyUser)
                ->get(route('superadmin.users.index', $this->companyA))
                ->assertForbidden();
        }

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.users.index', $this->companyA))
            ->assertOk();

        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login')->count());
    }

    public function test_every_login_route_is_forbidden_for_non_super_admins_and_writes_nothing(): void
    {
        // Guest first — `actingAs` stays in force for the rest of the test.
        $this->get(route('superadmin.users.index', $this->companyA))->assertRedirect('/login');

        $payload = [
            'name' => 'Gate Check',
            'email' => 'gate@alphamill.com',
            'password' => 'password123',
            'role' => 'operator',
            'reason' => 'gate check',
        ];

        $routes = [
            ['get', route('superadmin.users.index', $this->companyA), []],
            ['post', route('superadmin.users.store', $this->companyA), $payload],
            ['put', route('superadmin.users.update', [$this->companyA, $this->clerkA]), $payload],
            ['post', route('superadmin.users.password', [$this->companyA, $this->clerkA]), ['reason' => 'gate check']],
            ['post', route('superadmin.users.role', [$this->companyA, $this->clerkA]), ['role' => 'admin', 'reason' => 'gate check']],
            ['post', route('superadmin.users.block', [$this->companyA, $this->clerkA]), ['reason' => 'gate check']],
            ['post', route('superadmin.users.unblock', [$this->companyA, $this->clerkA]), ['reason' => 'gate check']],
            ['post', route('superadmin.users.revoke-sessions', [$this->companyA, $this->clerkA]), ['reason' => 'gate check']],
            ['post', route('superadmin.users.force-change', [$this->companyA, $this->clerkA]), ['reason' => 'gate check']],
        ];

        foreach ($routes as [$method, $uri, $data]) {
            $this->actingAs($this->adminA)->{$method}($uri, $data)->assertForbidden();
        }

        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login')->count());
        $this->assertSame(0, XUserControl::query()->count());
        $this->assertTrue((bool) $this->clerkA->fresh()->is_active);
    }

    // --------------------------------------------------------------- 25.2 CRUD

    public function test_creating_a_login_puts_it_in_the_company_with_the_role_and_one_audit_row(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.store', $this->companyA), [
                'name' => 'Ravi Kumar',
                'email' => 'ravi@alphamill.com',
                'password' => 'TempPass123!',
                'role' => 'operator',
                'reason' => 'New accounts clerk joined the mill',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $user = User::query()->where('email', 'ravi@alphamill.com')->firstOrFail();

        $this->assertSame($this->companyA->id, $user->company_id);
        $this->assertTrue($user->hasRole('operator'));
        $this->assertTrue((bool) $user->is_active);
        $this->assertTrue((bool) $user->must_change_password);
        $this->assertNull($user->last_login_at);
        $this->assertTrue(Hash::check('TempPass123!', $user->password));

        $audit = XControlAudit::query()
            ->where('control_area', 'login')
            ->where('action', 'user.created')
            ->firstOrFail();

        $this->assertSame($this->companyA->id, $audit->company_id);
        $this->assertSame('New accounts clerk joined the mill', $audit->reason);
        $this->assertStringNotContainsString(
            'TempPass123!',
            (string) json_encode($audit->only(['before_state', 'after_state', 'reason']))
        );

        // Shown once, in the UI only.
        $this->assertSame('TempPass123!', session('temp_password')['password']);

        // …and it really signs in.
        $this->flushSession();
        Auth::logout();

        $this->post('/login', ['email' => 'ravi@alphamill.com', 'password' => 'TempPass123!'])
            ->assertRedirect('/dashboard');
    }

    public function test_duplicate_email_is_refused_with_a_friendly_message(): void
    {
        $before = User::query()->count();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.store', $this->companyA), [
                'name' => 'Second Clerk',
                'email' => $this->clerkA->email,
                'password' => 'password123',
                'role' => 'operator',
                'reason' => 'Trying a duplicate',
            ])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString('already belongs to another login', (string) session('errors')->first('email'));
        $this->assertSame($before, User::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login')->count());
    }

    public function test_editing_a_login_fixes_a_typo_and_refuses_a_duplicate_email(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.users.update', [$this->companyA, $this->clerkA]), [
                'name' => 'Clerk One',
                'email' => 'clerk.one@alphamill.com',
                'reason' => 'Corrected a typo in the email',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertSame('clerk.one@alphamill.com', $this->clerkA->fresh()->email);
        $this->assertSame('Clerk One', $this->clerkA->fresh()->name);

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.users.update', [$this->companyA, $this->clerkA]), [
                'name' => 'Clerk One',
                'email' => $this->adminA->email,
                'reason' => 'Trying a duplicate',
            ])
            ->assertSessionHasErrors('email');

        $this->assertSame('clerk.one@alphamill.com', $this->clerkA->fresh()->email);
    }

    // --------------------------------------------------------------- 25.4 rails

    public function test_reset_password_shows_the_new_password_once_and_never_audits_it(): void
    {
        $this->clerkA->password = 'OldPass123!';
        $this->clerkA->save();

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.password', [$this->companyA, $this->clerkA]), [
                'reason' => 'Lost password reported by the mill',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $plain = (string) session('temp_password')['password'];
        $fresh = $this->clerkA->fresh();

        $this->assertNotSame('', $plain);
        $this->assertNotSame('OldPass123!', $plain);
        $this->assertTrue(Hash::check($plain, $fresh->password));
        $this->assertFalse(Hash::check('OldPass123!', $fresh->password));
        $this->assertTrue((bool) $fresh->must_change_password);
        $this->assertNotNull($fresh->password_changed_at);

        $audits = XControlAudit::query()->where('control_area', 'login')->get();
        $this->assertNotEmpty($audits);
        foreach ($audits as $audit) {
            $this->assertStringNotContainsString(
                $plain,
                (string) json_encode($audit->only(['before_state', 'after_state', 'reason']))
            );
        }
    }

    public function test_the_reset_password_works_and_the_old_one_stops_working(): void
    {
        $this->clerkA->password = 'OldPass123!';
        $this->clerkA->save();

        $plain = app(CompanyUserControlService::class)->resetPassword(
            $this->companyA,
            $this->clerkA,
            $this->superAdmin,
            'Lost password reported'
        );

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'OldPass123!'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => $plain])
            ->assertRedirect('/dashboard');
    }

    public function test_block_refuses_the_next_sign_in_and_unblock_brings_it_back(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.block', [$this->companyA, $this->clerkA]), [
                'reason' => 'Reported by the mill owner',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertFalse((bool) $this->clerkA->fresh()->is_active);

        $control = XUserControl::query()->where('user_id', $this->clerkA->id)->firstOrFail();
        $this->assertNotNull($control->blocked_at);
        $this->assertSame('Reported by the mill owner', $control->blocked_reason);
        $this->assertSame($this->superAdmin->id, $control->blocked_by);

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.users.index', $this->companyA))
            ->assertOk()
            ->assertSee('Blocked')
            ->assertSee('Reported by the mill owner');

        // Unblock.
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.unblock', [$this->companyA, $this->clerkA]), [
                'reason' => 'Suspicion cleared',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertTrue((bool) $this->clerkA->fresh()->is_active);
        $this->assertNull(XUserControl::query()->where('user_id', $this->clerkA->id)->firstOrFail()->blocked_at);
    }

    public function test_a_blocked_login_is_refused_with_a_friendly_message(): void
    {
        app(CompanyUserControlService::class)->block(
            $this->companyA,
            $this->clerkA,
            $this->superAdmin,
            'Reported by the mill owner'
        );

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'blocked by the platform administrator',
            (string) session('errors')->first('email')
        );
        $this->assertGuest();
    }

    public function test_blocking_also_ends_that_users_open_sessions(): void
    {
        $this->insertSession('sess-clerk', $this->clerkA->id);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.block', [$this->companyA, $this->clerkA]), [
                'reason' => 'Laptop reported stolen',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-clerk']);
    }

    public function test_revoke_sessions_drops_the_target_rows_and_never_the_actors(): void
    {
        $this->insertSession('sess-clerk', $this->clerkA->id);
        $this->insertSession('sess-super', $this->superAdmin->id);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.revoke-sessions', [$this->companyA, $this->clerkA]), [
                'reason' => 'Laptop reported stolen',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertDatabaseMissing('sessions', ['id' => 'sess-clerk']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-super']);
        $this->assertStringContainsString('ended', (string) session('success'));

        $this->assertTrue(
            XControlAudit::query()
                ->where('control_area', 'login')
                ->where('action', 'sessions.revoked')
                ->exists()
        );
    }

    public function test_a_super_admin_cannot_revoke_their_own_sessions_or_block_their_own_login(): void
    {
        $this->insertSession('sess-super', $this->superAdmin->id);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.revoke-sessions', [$this->companyA, $this->superAdmin]), [
                'reason' => 'Trying to sign myself out',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertStringContainsString(
            'your own sessions',
            (string) session('errors')->first('reason')
        );
        $this->assertDatabaseHas('sessions', ['id' => 'sess-super']);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.block', [$this->companyA, $this->superAdmin]), [
                'reason' => 'Trying to block myself',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertStringContainsString(
            'your own login',
            (string) session('errors')->first('reason')
        );
        $this->assertTrue((bool) $this->superAdmin->fresh()->is_active);
    }

    public function test_role_change_refuses_super_admin(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.role', [$this->companyA, $this->clerkA]), [
                'role' => 'super-admin',
                'reason' => 'Promote to platform admin',
            ])
            ->assertSessionHasErrors('role');

        $this->assertStringContainsString(
            'Super-Admin is granted only by the platform administrator',
            (string) session('errors')->first('role')
        );
        $this->assertFalse($this->clerkA->fresh()->hasRole('super-admin'));
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login')->count());

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.role', [$this->companyA, $this->clerkA]), [
                'role' => 'manager',
                'reason' => 'Promoted to manager',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertTrue($this->clerkA->fresh()->hasRole('manager'));
    }

    public function test_cross_company_user_ids_are_403_on_every_user_route(): void
    {
        $originalName = $this->userB->name;
        $originalEmail = $this->userB->email;

        $routes = [
            ['put', route('superadmin.users.update', [$this->companyA, $this->userB]), [
                'name' => 'Hijacked', 'email' => 'hijack@betamill.com', 'reason' => 'cross company',
            ]],
            ['post', route('superadmin.users.password', [$this->companyA, $this->userB]), ['reason' => 'cross company']],
            ['post', route('superadmin.users.role', [$this->companyA, $this->userB]), ['role' => 'viewer', 'reason' => 'cross company']],
            ['post', route('superadmin.users.block', [$this->companyA, $this->userB]), ['reason' => 'cross company']],
            ['post', route('superadmin.users.unblock', [$this->companyA, $this->userB]), ['reason' => 'cross company']],
            ['post', route('superadmin.users.revoke-sessions', [$this->companyA, $this->userB]), ['reason' => 'cross company']],
            ['post', route('superadmin.users.force-change', [$this->companyA, $this->userB]), ['reason' => 'cross company']],
        ];

        foreach ($routes as [$method, $uri, $data]) {
            $this->actingAs($this->superAdmin)->{$method}($uri, $data)->assertForbidden();
        }

        // Nothing changed in the other company, and nothing was audited.
        $this->assertSame($originalName, $this->userB->fresh()->name);
        $this->assertSame($originalEmail, $this->userB->fresh()->email);
        $this->assertTrue((bool) $this->userB->fresh()->is_active);
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login')->count());
        $this->assertSame(0, XUserControl::query()->count());
    }

    public function test_force_change_can_be_turned_on_and_off_over_http(): void
    {
        $this->assertFalse((bool) $this->clerkA->fresh()->must_change_password);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.force-change', [$this->companyA, $this->clerkA]), [
                'value' => 1,
                'reason' => 'First sign-in after joining',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertTrue((bool) $this->clerkA->fresh()->must_change_password);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.force-change', [$this->companyA, $this->clerkA]), [
                'value' => 0,
                'reason' => 'Password already changed',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertFalse((bool) $this->clerkA->fresh()->must_change_password);
    }

    // ------------------------------------------------------------ audit + reasons

    public function test_every_login_action_writes_exactly_one_audit_row_with_a_non_empty_reason(): void
    {
        $service = app(CompanyUserControlService::class);

        $created = $service->create($this->companyA, [
            'name' => 'Audit Clerk',
            'email' => 'audit@alphamill.com',
            'password' => 'TempPass123!',
            'role' => 'viewer',
        ], $this->superAdmin, 'Created for the audit test');

        $service->update($this->companyA, $created, [
            'name' => 'Audit Clerk Renamed',
            'email' => 'audit@alphamill.com',
        ], $this->superAdmin, 'Renamed for the audit test');

        $service->resetPassword($this->companyA, $created, $this->superAdmin, 'Reset for the audit test');
        $service->updateRole($this->companyA, $created, 'operator', $this->superAdmin, 'Role for the audit test');
        $service->setForceChange($this->companyA, $created, true, $this->superAdmin, 'Force for the audit test');
        $service->block($this->companyA, $created, $this->superAdmin, 'Block for the audit test');
        $service->unblock($this->companyA, $created, $this->superAdmin, 'Unblock for the audit test');
        $service->revokeSessions($this->companyA, $created, $this->superAdmin, 'Revoke for the audit test');

        $audits = XControlAudit::query()->where('control_area', 'login')->orderBy('id')->get();

        $this->assertCount(8, $audits);
        $this->assertSame([
            'user.created',
            'user.updated',
            'password.reset',
            'role.changed',
            'force_change.set',
            'login.blocked',
            'login.unblocked',
            'sessions.revoked',
        ], $audits->pluck('action')->all());

        foreach ($audits as $audit) {
            $this->assertNotSame('', trim((string) $audit->reason));
            $this->assertSame($this->companyA->id, $audit->company_id);
            $this->assertSame($this->superAdmin->id, $audit->actor_id);
        }
    }

    public function test_a_blank_reason_is_refused_by_the_service(): void
    {
        $this->expectException(SuperAdminException::class);
        $this->expectExceptionMessage('A change reason is required');

        app(CompanyUserControlService::class)->block(
            $this->companyA,
            $this->clerkA,
            $this->superAdmin,
            '   '
        );
    }

    public function test_blank_reason_over_http_never_reaches_the_service(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.store', $this->companyA), [
                'name' => 'No Reason',
                'email' => 'noreason@alphamill.com',
                'password' => 'password123',
                'role' => 'operator',
                'reason' => '',
            ])
            ->assertSessionHasErrors('reason');

        $this->assertSame(0, User::query()->where('email', 'noreason@alphamill.com')->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login')->count());
    }

    // ------------------------------------------------------------- 25.3 screens

    public function test_the_screen_shows_status_flags_and_never_offers_super_admin(): void
    {
        $this->clerkA->must_change_password = true;
        $this->clerkA->save();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.users.index', $this->companyA))
            ->assertOk()
            ->assertSee('Add a login')
            ->assertSee($this->clerkA->email)
            ->assertSee('Never signed in')
            ->assertSee('Change at next sign-in')
            ->assertSee('Create login')
            // Super-Admin is absent from every role dropdown on the page.
            ->assertDontSee('value="super-admin"', false);
    }

    public function test_the_control_panel_shows_card_six_linking_to_the_login_center(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.show', $this->companyA))
            ->assertOk()
            ->assertSee('6. Company Logins & Access')
            ->assertSee(route('superadmin.users.index', $this->companyA), false)
            ->assertSee('Open Company Logins');
    }

    public function test_last_login_at_is_stamped_by_the_login_path(): void
    {
        $this->assertNull($this->clerkA->fresh()->last_login_at);

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertNotNull($this->clerkA->fresh()->last_login_at);
    }

    private function insertSession(string $id, int $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => base64_encode('payload'),
            'last_activity' => time(),
        ]);
    }
}
