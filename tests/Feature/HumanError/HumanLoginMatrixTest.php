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

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class HumanLoginMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->company = Company::create(['code' => 'HLOG', 'name' => 'Human Login Mill', 'is_active' => true]);
    }

    public function test_all_five_roles_log_in_and_respect_superadmin_portal_boundary(): void
    {
        foreach (['viewer', 'operator', 'manager', 'admin', 'super-admin'] as $role) {
            $user = User::factory()->create([
                'company_id' => $this->company->id,
                'username' => 'user_'.str_replace('-', '_', $role),
            ]);
            $user->assignRole($role);

            $this->flushSession();
            Auth::logout();

            if ($role === 'super-admin') {
                // Super-Admin/root accounts are not permitted on company /login and receive the generic failure message.
                $res = $this->post('/login', [
                    'email' => $user->username,
                    'password' => 'password',
                ]);
                $res->assertSessionHasErrors('email');
                $this->assertGuest();

                $this->post('/super-admin', [
                    'email' => $user->username,
                    'password' => 'password',
                ])->assertRedirect('/superadmin');
                $this->assertAuthenticatedAs($user);
                $this->get('/superadmin')->assertOk();
            } else {
                $res = $this->post('/login', [
                    'email' => $user->username,
                    'password' => 'password',
                ]);

                $res->assertRedirect('/dashboard');
                $this->assertAuthenticatedAs($user);
                $this->get('/superadmin')->assertForbidden();
            }
        }
    }

    public function test_five_wrong_passwords_trigger_lockout_message(): void
    {
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('operator');

        $throttleKey = Str::transliterate(Str::lower($user->email).'|127.0.0.1');
        RateLimiter::clear($throttleKey);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => $user->email,
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        // 6th attempt must show the throttle lockout message.
        $res = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $res->assertSessionHasErrors('email');
        $message = session('errors')->first('email');
        $this->assertStringContainsString('Too many login attempts', $message);
        $this->assertGuest();

        RateLimiter::clear($throttleKey);
    }

    public function test_remember_me_and_session_expiry_redirect(): void
    {
        $user = User::factory()->create(['company_id' => $this->company->id]);
        $user->assignRole('viewer');

        $res = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            'remember' => 'on',
        ]);

        $res->assertRedirect('/dashboard');
        $this->assertNotNull($user->fresh()->remember_token);

        // Expired / unauthenticated session redirects cleanly to /login.
        $this->post('/logout');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/masters/products')->assertRedirect('/login');
    }

    public function test_deactivated_company_refuses_regular_user_but_allows_super_admin(): void
    {
        $inactive = Company::create(['code' => 'DEAD', 'name' => 'Inactive Mill', 'is_active' => false]);

        $admin = User::factory()->create(['company_id' => $inactive->id]);
        $admin->assignRole('admin');

        $this->post('/login', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $superAdmin = User::factory()->create(['company_id' => $inactive->id]);
        $superAdmin->assignRole('super-admin');

        $this->post('/login', [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/super-admin', [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('superadmin.index', absolute: false));
        $this->assertAuthenticatedAs($superAdmin);
    }

    public function test_super_admin_portal_boundary_rejects_regular_admin(): void
    {
        $admin = User::factory()->create(['company_id' => $this->company->id]);
        $admin->assignRole('admin');

        $this->post('/super-admin', [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $superAdmin = User::factory()->create(['company_id' => $this->company->id]);
        $superAdmin->assignRole('super-admin');

        $this->post('/super-admin', [
            'email' => $superAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('superadmin.index', absolute: false));
        $this->assertAuthenticatedAs($superAdmin);
    }
}
