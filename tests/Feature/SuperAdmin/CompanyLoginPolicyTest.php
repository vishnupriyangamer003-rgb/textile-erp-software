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
use App\Models\SuperAdmin\XLoginPolicy;
use App\Models\SuperAdmin\XUserControl;
use App\Models\User;
use App\Support\SuperAdmin\LoginPolicyService;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * PLAN Phase 26 — Per-Company Login Policies & Session Rules.
 *
 * Super-Admin sets the sign-in rules for one company (minimum password length,
 * password expiry, wrong-attempt lockout, session length, "Remember me" and
 * first-sign-in change) and the rules are enforced on the login path, on every
 * authenticated request, and on every password form — never leaking across a
 * company boundary and never changing a company that has no row.
 */
class CompanyLoginPolicyTest extends TestCase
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

        $this->companyA = Company::create(['code' => 'POLA', 'name' => 'Alpha Mill', 'is_active' => true]);
        $this->companyB = Company::create(['code' => 'POLB', 'name' => 'Beta Mill', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->adminA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->adminA->assignRole('admin');

        $this->clerkA = User::factory()->create(['company_id' => $this->companyA->id]);
        $this->clerkA->assignRole('operator');

        $this->userB = User::factory()->create(['company_id' => $this->companyB->id]);
        $this->userB->assignRole('admin');
    }

    // ------------------------------------------------------------- 26.1 schema

    public function test_the_policy_table_exists_and_defaults_apply_without_a_row(): void
    {
        $this->assertTrue(
            Schema::connection(config('superadmin.connection'))->hasTable('x_login_policies')
        );

        $this->assertNull(
            XLoginPolicy::query()->where('company_id', $this->companyA->id)->first()
        );

        $resolver = app(SuperAdminControlResolver::class);

        // No row, unknown company, null company — all four safe-default rules.
        $this->assertSame(XLoginPolicy::DEFAULTS, $resolver->loginPolicy($this->companyA->id));
        $this->assertSame(XLoginPolicy::DEFAULTS, $resolver->loginPolicy(null));
        $this->assertSame(XLoginPolicy::DEFAULTS, $resolver->loginPolicy(0));

        // …and a login still works on those defaults.
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');
    }

    public function test_the_control_panel_shows_card_seven_with_plain_english_helper_text(): void
    {
        $this->get(route('superadmin.show', $this->companyA))->assertRedirect('/login');

        $this->actingAs($this->adminA)
            ->get(route('superadmin.show', $this->companyA))
            ->assertForbidden();

        $this->actingAs($this->superAdmin)
            ->get(route('superadmin.show', $this->companyA))
            ->assertOk()
            ->assertSee('7. Login & Session Policy')
            ->assertSee('A user who types the wrong password')
            ->assertSee('is locked out for')
            ->assertSee('Save login policy')
            ->assertSee('platform activity log');
    }

    // ------------------------------------------------------------- 26.4 writer

    public function test_saving_the_policy_creates_the_row_writes_one_audit_and_refreshes_the_rules(): void
    {
        // Warm the resolver cache with the defaults first.
        $warmed = app(SuperAdminControlResolver::class)->loginPolicy($this->companyA->id);
        $this->assertSame(8, $warmed['password_min_length']);
        $this->assertTrue($warmed['allow_remember_me']);

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.login-policy.update', $this->companyA), [
                'password_min_length' => 12,
                'password_expiry_days' => 90,
                'lockout_attempts' => 4,
                'lockout_minutes' => 30,
                'session_minutes' => 60,
                'allow_remember_me' => '0',
                'require_change_on_first_login' => '1',
                'reason' => 'Tighten sign-in rules for the mill floor',
            ])
            ->assertRedirect(route('superadmin.show', $this->companyA));

        $policy = XLoginPolicy::query()->where('company_id', $this->companyA->id)->firstOrFail();

        $this->assertSame(12, (int) $policy->password_min_length);
        $this->assertSame(90, (int) $policy->password_expiry_days);
        $this->assertSame(4, (int) $policy->lockout_attempts);
        $this->assertSame(30, (int) $policy->lockout_minutes);
        $this->assertSame(60, (int) $policy->session_minutes);
        $this->assertFalse((bool) $policy->allow_remember_me);
        $this->assertTrue((bool) $policy->require_change_on_first_login);

        $audit = XControlAudit::query()
            ->where('company_id', $this->companyA->id)
            ->where('control_area', 'login_policy')
            ->firstOrFail();

        $this->assertSame('login_policy.created', $audit->action);
        $this->assertSame('Tighten sign-in rules for the mill floor', $audit->reason);
        $this->assertSame(12, (int) ($audit->after_state['password_min_length'] ?? 0));

        // The resolver cache was flushed, so the very next read sees the new rules.
        $after = app(SuperAdminControlResolver::class)->loginPolicy($this->companyA->id);
        $this->assertSame(12, $after['password_min_length']);
        $this->assertFalse($after['allow_remember_me']);

        // Company B is untouched.
        $this->assertSame(XLoginPolicy::DEFAULTS, app(SuperAdminControlResolver::class)->loginPolicy($this->companyB->id));
        $this->assertSame(0, XLoginPolicy::query()->where('company_id', $this->companyB->id)->count());
    }

    public function test_blank_reason_and_out_of_range_values_are_refused(): void
    {
        $payload = [
            'password_min_length' => 12,
            'password_expiry_days' => 90,
            'lockout_attempts' => 4,
            'lockout_minutes' => 30,
            'session_minutes' => 60,
            'allow_remember_me' => '1',
            'require_change_on_first_login' => '0',
            'reason' => 'Tighten sign-in rules',
        ];

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.login-policy.update', $this->companyA), array_merge($payload, ['reason' => '   ']))
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.login-policy.update', $this->companyA), array_merge($payload, ['password_min_length' => 999]))
            ->assertSessionHasErrors('password_min_length');

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.login-policy.update', $this->companyA), array_merge($payload, ['lockout_attempts' => 2]))
            ->assertSessionHasErrors('lockout_attempts');

        $this->actingAs($this->superAdmin)
            ->put(route('superadmin.login-policy.update', $this->companyA), array_merge($payload, ['session_minutes' => 1]))
            ->assertSessionHasErrors('session_minutes');

        $this->assertSame(0, XLoginPolicy::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login_policy')->count());

        // The service refuses a blank reason on its own too (SuperAdminException).
        $this->expectException(SuperAdminException::class);

        app(LoginPolicyService::class)->save(
            $this->companyA,
            XLoginPolicy::DEFAULTS,
            $this->superAdmin,
            '   ',
        );
    }

    public function test_only_super_admin_can_change_the_policy(): void
    {
        $payload = [
            'password_min_length' => 12,
            'password_expiry_days' => 90,
            'lockout_attempts' => 4,
            'lockout_minutes' => 30,
            'session_minutes' => 60,
            'allow_remember_me' => '1',
            'require_change_on_first_login' => '1',
            'reason' => 'Trying to move the rules',
        ];

        // Guest first: `actingAs()` sticks for the rest of the test.
        $this->put(route('superadmin.login-policy.update', $this->companyA), $payload)
            ->assertRedirect('/login');

        $this->actingAs($this->adminA)
            ->put(route('superadmin.login-policy.update', $this->companyA), $payload)
            ->assertForbidden();

        $this->assertSame(0, XLoginPolicy::query()->count());
        $this->assertSame(0, XControlAudit::query()->where('control_area', 'login_policy')->count());
    }

    // ------------------------------------------------------------- 26.3 lockout

    public function test_lockout_after_the_configured_attempts_and_automatic_unlock(): void
    {
        $this->setPolicy($this->companyA, ['lockout_attempts' => 3, 'lockout_minutes' => 15]);

        $key = $this->throttleKey($this->clerkA);

        for ($i = 0; $i < 3; $i++) {
            // Clear the IP-based limiter so ONLY the per-account policy counts.
            RateLimiter::clear($key);
            $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $control = XUserControl::query()->where('user_id', $this->clerkA->id)->firstOrFail();
        $this->assertTrue($control->locked_until->isFuture());

        // Even the CORRECT password is refused while the lock stands.
        RateLimiter::clear($key);
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $message = (string) session('errors')->first('email');
        $this->assertStringContainsString('Too many wrong attempts', $message);
        $this->assertStringContainsString('15 minutes', $message);
        $this->assertGuest();

        // …and the account unlocks itself after `lockout_minutes`.
        $this->travel(16)->minutes();

        RateLimiter::clear($key);
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertNull($control->fresh()->locked_until);
        $this->assertSame(0, (int) $control->fresh()->failed_attempts);
    }

    public function test_a_successful_sign_in_clears_the_wrong_attempt_counter(): void
    {
        $key = $this->throttleKey($this->clerkA);

        RateLimiter::clear($key);
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'wrong-one'])
            ->assertSessionHasErrors('email');

        RateLimiter::clear($key);
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'wrong-two'])
            ->assertSessionHasErrors('email');

        $this->assertSame(2, (int) XUserControl::query()->where('user_id', $this->clerkA->id)->value('failed_attempts'));

        RateLimiter::clear($key);
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertSame(0, (int) XUserControl::query()->where('user_id', $this->clerkA->id)->value('failed_attempts'));
        $this->assertNotNull($this->clerkA->fresh()->last_login_at);
    }

    // --------------------------------------------------- 26.3 expiry & forced change

    public function test_expired_password_forces_the_change_screen_and_then_lets_the_user_through(): void
    {
        $this->setPolicy($this->companyA, ['password_expiry_days' => 30]);
        $this->clerkA->forceFill([
            'password_changed_at' => now()->subDays(60),
            'must_change_password' => false,
        ])->save();

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        // Every other route is held until the password is renewed.
        $this->get('/dashboard')->assertRedirect(route('password.force'));
        $this->get('/units')->assertRedirect(route('password.force'));

        $this->get(route('password.force'))
            ->assertOk()
            ->assertSee('Choose a new password')
            ->assertSee('older than 30 days');

        $this->post(route('password.force.store'), [
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect('/dashboard');

        $fresh = $this->clerkA->fresh();
        $this->assertFalse((bool) $fresh->must_change_password);
        $this->assertTrue($fresh->password_changed_at->gt(now()->subMinute()));

        $this->get('/dashboard')->assertOk();
    }

    public function test_password_expiry_never_applies_when_it_is_switched_off(): void
    {
        // Company B has no row at all → `password_expiry_days = null`.
        $this->userB->forceFill([
            'password_changed_at' => now()->subYears(3),
            'must_change_password' => false,
        ])->save();

        $this->post('/login', ['email' => $this->userB->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();
    }

    public function test_require_change_on_first_login_blocks_every_other_route_until_changed(): void
    {
        $this->setPolicy($this->companyA, ['require_change_on_first_login' => true]);
        $this->clerkA->forceFill([
            'must_change_password' => false,
            'password_changed_at' => null,
        ])->save();

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertRedirect(route('password.force'));
        $this->get('/units')->assertRedirect(route('password.force'));

        // The change screen itself and the change POST are the only way through.
        $this->get(route('password.force'))->assertOk();

        $this->post(route('password.force.store'), [
            'password' => 'my-own-password',
            'password_confirmation' => 'my-own-password',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();
        $this->get('/units')->assertOk();

        // Once changed, the policy no longer holds the login.
        $this->assertNotNull($this->clerkA->fresh()->password_changed_at);
    }

    // ------------------------------------------------------ 26.3 remember me

    public function test_remember_me_is_hidden_and_refused_when_the_company_turns_it_off(): void
    {
        // Default policy: the box is offered.
        $this->get('/login')->assertOk()->assertSee('name="remember"', false);

        $this->setPolicy($this->companyA, ['allow_remember_me' => false]);

        // The POST is refused server-side even though the box was ticked.
        $this->post('/login', [
            'email' => $this->clerkA->email,
            'password' => 'password',
            'remember' => 'on',
        ])->assertSessionHasErrors('remember');

        $this->assertGuest();
        $this->assertStringContainsString(
            'Remember me is turned off',
            (string) session('errors')->first('remember')
        );

        // The re-rendered form (old input carries the identifier) hides the box.
        $this->get('/login')->assertOk()->assertDontSee('name="remember"', false);

        // …and an ordinary sign-in without it still works.
        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');
    }

    // ------------------------------------------------------ 26.3 session window

    public function test_the_session_ends_after_the_configured_minutes(): void
    {
        $this->setPolicy($this->companyA, ['session_minutes' => 5]);

        $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk();

        // Ten minutes in, with a five-minute window: signed out with a reason.
        $this->withSession(['login_policy_at' => now()->subMinutes(10)->toDateTimeString()])
            ->get('/dashboard')
            ->assertRedirect('/login');

        $this->assertGuest();
        $this->assertStringContainsString('5 minutes', (string) session('error'));
    }

    // --------------------------------------------------------- 26.5 isolation

    public function test_weak_password_is_refused_with_the_configured_minimum_in_the_message(): void
    {
        $this->setPolicy($this->companyA, ['password_min_length' => 12]);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.store', $this->companyA), [
                'name' => 'Short Password',
                'email' => 'short@alphamill.com',
                'password' => 'short123',
                'role' => 'operator',
                'reason' => 'Checking the company minimum',
            ])
            ->assertSessionHasErrors('password');

        $this->assertStringContainsString('12', (string) session('errors')->first('password'));
        $this->assertSame(0, User::query()->where('email', 'short@alphamill.com')->count());

        // A password that meets the minimum is accepted.
        $this->post(route('superadmin.users.store', $this->companyA), [
            'name' => 'Long Password',
            'email' => 'long@alphamill.com',
            'password' => 'long-enough-pass',
            'role' => 'operator',
            'reason' => 'Checking the company minimum',
        ])->assertRedirect(route('superadmin.users.index', $this->companyA));

        $this->assertSame(1, User::query()->where('email', 'long@alphamill.com')->count());
    }

    public function test_company_a_policy_never_affects_company_b(): void
    {
        $this->setPolicy($this->companyA, ['password_min_length' => 12, 'lockout_attempts' => 3]);

        // Company B still runs on the defaults: 8 characters, no lockout.
        $this->assertSame(8, app(SuperAdminControlResolver::class)->loginPolicy($this->companyB->id)['password_min_length']);

        $this->actingAs($this->superAdmin)
            ->post(route('superadmin.users.store', $this->companyB), [
                'name' => 'Beta Clerk',
                'email' => 'clerk@betamill.com',
                'password' => 'short123',
                'role' => 'operator',
                'reason' => 'Company B keeps the default minimum',
            ])
            ->assertRedirect(route('superadmin.users.index', $this->companyB));

        $this->assertSame(1, User::query()->where('email', 'clerk@betamill.com')->count());

        // A lockout in Company A never touches a Company B login.
        $key = $this->throttleKey($this->clerkA);
        for ($i = 0; $i < 3; $i++) {
            RateLimiter::clear($key);
            $this->post('/login', ['email' => $this->clerkA->email, 'password' => 'wrong'])
                ->assertSessionHasErrors('email');
        }

        RateLimiter::clear($this->throttleKey($this->userB));
        $this->post('/login', ['email' => $this->userB->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');
    }

    public function test_the_profile_password_form_honours_the_policy_minimum(): void
    {
        $this->setPolicy($this->companyA, ['password_min_length' => 14]);

        $this->actingAs($this->clerkA)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'too-short',
                'password_confirmation' => 'too-short',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->actingAs($this->clerkA)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'a-much-longer-password',
                'password_confirmation' => 'a-much-longer-password',
            ])
            ->assertSessionHas('status', 'password-updated');

        $fresh = $this->clerkA->fresh();
        $this->assertFalse((bool) $fresh->must_change_password);
        $this->assertTrue($fresh->password_changed_at->gt(now()->subMinute()));
    }

    // --------------------------------------------------------------- helpers

    private function setPolicy(Company $company, array $attributes): XLoginPolicy
    {
        $policy = XLoginPolicy::query()->firstOrNew(['company_id' => $company->id]);
        $policy->fill(array_merge(XLoginPolicy::DEFAULTS, $attributes));
        $policy->save();

        app(SuperAdminControlResolver::class)->forget($company->id);

        return $policy;
    }

    private function throttleKey(User $user): string
    {
        return Str::transliterate(Str::lower($user->email).'|127.0.0.1');
    }
}
