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

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_quick_access_logins_card_shows_on_company_login_without_superadmin_leak(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Demo Logins')
            ->assertSee('Company Admin')
            ->assertDontSee('/super-admin')
            ->assertDontSee('superadmin')
            ->assertDontSee('Developer?');

        app()->detectEnvironment(static fn () => 'local');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Mill Logins (Local Dev)')
            ->assertSee('Company Admin')
            ->assertDontSee('/super-admin')
            ->assertDontSee('superadmin')
            ->assertDontSee('Developer?');

        $this->get('/')
            ->assertOk()
            ->assertSee('Company Admin')
            ->assertDontSee('/super-admin')
            ->assertDontSee('superadmin')
            ->assertDontSee('Developer?');
    }

    public function test_superadmin_logout_can_choose_superadmin_or_admin_login_and_regular_user_cannot(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super-admin');

        $this->actingAs($superAdmin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Where would you like to go?', false)
            ->assertSee('Super-Admin Login', false)
            ->assertSee('Admin / Company Login', false);

        $this->actingAs($superAdmin)
            ->post('/logout', ['redirect_to' => 'superadmin'])
            ->assertRedirect('/super-admin');
        $this->assertGuest();

        $this->actingAs($superAdmin)
            ->post('/logout', ['redirect_to' => 'login'])
            ->assertRedirect('/');
        $this->assertGuest();

        // Regular user cannot be redirected to /super-admin even if redirect_to is forged.
        $regular = User::factory()->create();
        $regular->assignRole('admin');
        $this->actingAs($regular)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Where would you like to go?', false);

        $this->actingAs($regular)
            ->post('/logout', ['redirect_to' => 'superadmin'])
            ->assertRedirect('/');
    }
}
