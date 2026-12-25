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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SessionSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_authenticated_user_can_view_advanced_session_and_login_settings(): void
    {
        $companyAdmin = User::factory()->create();
        $companyAdmin->assignRole('admin');

        $this->actingAs($companyAdmin)
            ->get('/profile/sessions')
            ->assertForbidden();

        $this->actingAs($companyAdmin)
            ->get('/profile')
            ->assertOk()
            ->assertDontSee('/profile/sessions')
            ->assertDontSee('Session &amp; Login Settings', false);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super-admin');

        $this->actingAs($superAdmin)
            ->get('/profile/sessions')
            ->assertOk()
            ->assertSee('Advanced Session &amp; Login Settings', false)
            ->assertSee('/super-admin')
            ->assertSee('Open /super-admin in New Tab');
    }

    public function test_user_can_revoke_other_sessions_and_vault_accounts_safely(): void
    {
        config(['session.driver' => 'database']);

        $user = User::factory()->create();
        $user->assignRole('super-admin');
        $otherUser = User::factory()->create();

        DB::table('sessions')->insert([
            [
                'id' => 'other-device-1',
                'user_id' => $user->id,
                'ip_address' => '10.0.0.5',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0',
                'payload' => 'a:0:{}',
                'last_activity' => now()->subMinutes(15)->timestamp,
            ],
            [
                'id' => 'other-device-2',
                'user_id' => $user->id,
                'ip_address' => '10.0.0.6',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Firefox/120.0',
                'payload' => 'a:0:{}',
                'last_activity' => now()->subMinutes(5)->timestamp,
            ],
            [
                'id' => 'stranger-session',
                'user_id' => $otherUser->id,
                'ip_address' => '10.0.0.99',
                'user_agent' => 'Mozilla/5.0',
                'payload' => 'a:0:{}',
                'last_activity' => now()->timestamp,
            ],
        ]);

        // Wrong password cannot sign out other sessions.
        $this->actingAs($user)
            ->delete('/profile/sessions/others', ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseHas('sessions', ['id' => 'other-device-1']);

        // Correct password revokes user's other sessions only, leaving stranger untouched.
        $this->actingAs($user)
            ->delete('/profile/sessions/others', ['password' => 'password'])
            ->assertRedirect('/profile/sessions')
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-1']);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-2']);
        $this->assertDatabaseHas('sessions', ['id' => 'stranger-session']);

        // Remove secondary account from multi-tab vault.
        $this->actingAs($user)
            ->withSession([
                'erp_auth_vault' => [
                    $user->id => ['id' => $user->id, 'name' => $user->name, 'username' => $user->email, 'role' => 'admin'],
                    $otherUser->id => ['id' => $otherUser->id, 'name' => $otherUser->name, 'username' => $otherUser->email, 'role' => 'operator'],
                ],
            ])
            ->delete("/profile/sessions/vault/{$otherUser->id}")
            ->assertRedirect('/profile/sessions')
            ->assertSessionHas('success');
    }
}
