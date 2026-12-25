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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LoginSecurityTimerAndCaptchaTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_login_renders_timer_and_logical_captcha(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertSee('name="_challenge_token"', false)
            ->assertSee('name="captcha_answer"', false)
            ->assertSee('Logical security check', false)
            ->assertSessionHas('erp_login_challenge.company')
            ->assertSessionHas('erp_login_captcha');
    }

    public function test_company_login_rejects_wrong_captcha_and_rotates_challenge(): void
    {
        $user = User::factory()->create();

        $this->get('/login')->assertOk();
        $token = session('erp_login_challenge.company.token');
        $oldAnswer = session('erp_login_captcha.answer');

        $wrong = $oldAnswer === '999' ? '998' : '999';

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            '_challenge_token' => $token,
            'captcha_answer' => $wrong,
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors('captcha_answer');

        $this->assertGuest();
        $this->assertNotSame($token, session('erp_login_challenge.company.token'));
    }

    public function test_company_login_rejects_expired_timer_from_network_lag(): void
    {
        $user = User::factory()->create();

        $this->get('/login')->assertOk();
        $token = session('erp_login_challenge.company.token');
        $answer = session('erp_login_captcha.answer');

        $this->travel(185)->seconds();

        $response = $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            '_challenge_token' => $token,
            'captcha_answer' => $answer,
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_company_login_succeeds_with_valid_timer_and_captcha(): void
    {
        $user = User::factory()->create();

        $this->get('/login')->assertOk();
        $token = session('erp_login_challenge.company.token');
        $answer = session('erp_login_captcha.answer');

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
            '_challenge_token' => $token,
            'captcha_answer' => $answer,
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_superadmin_login_uses_timer_only_without_captcha(): void
    {
        Role::findOrCreate('super-admin');
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super-admin');

        $page = $this->get('/super-admin');
        $page->assertOk()
            ->assertSee('name="_challenge_token"', false)
            ->assertSee('Security Window', false)
            ->assertDontSee('name="captcha_answer"', false)
            ->assertSessionHas('erp_login_challenge.superadmin');

        $token = session('erp_login_challenge.superadmin.token');

        // Expired timer is rejected
        $this->travel(185)->seconds();
        $this->from('/super-admin')->post('/super-admin', [
            'email' => $superAdmin->email,
            'password' => 'password',
            '_challenge_token' => $token,
        ])->assertRedirect('/super-admin')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Fresh token succeeds without any captcha
        $freshToken = session('erp_login_challenge.superadmin.token');
        $this->post('/super-admin', [
            'email' => $superAdmin->email,
            'password' => 'password',
            '_challenge_token' => $freshToken,
        ])->assertRedirect(route('superadmin.index'));

        $this->assertAuthenticatedAs($superAdmin);
    }

    public function test_challenge_refresh_endpoint_returns_captcha_only_for_company(): void
    {
        $companyJson = $this->getJson(route('login.challenge', ['portal' => 'company']));
        $companyJson->assertOk()
            ->assertJsonStructure(['token', 'expires_at', 'ttl', 'captcha_svg']);

        $superJson = $this->getJson(route('login.challenge', ['portal' => 'superadmin']));
        $superJson->assertOk()
            ->assertJsonStructure(['token', 'expires_at', 'ttl'])
            ->assertJsonMissingPath('captcha_svg');
    }

    public function test_company_login_rejects_superadmin_and_root_with_generic_auth_failed_message(): void
    {
        Role::findOrCreate('super-admin');
        $root = User::factory()->create(['username' => 'root']);
        $root->assignRole('super-admin');

        $this->get('/login')->assertOk();
        $token = session('erp_login_challenge.company.token');
        $answer = session('erp_login_captcha.answer');

        $response = $this->from('/login')->post('/login', [
            'email' => 'root',
            'password' => 'password',
            '_challenge_token' => $token,
            'captcha_answer' => $answer,
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);

        $this->assertGuest();
    }
}
