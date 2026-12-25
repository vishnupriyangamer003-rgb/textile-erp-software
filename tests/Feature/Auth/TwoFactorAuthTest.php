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

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Support\Auth\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TwoFactorAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_enable_confirm_login_with_totp_and_disable(): void
    {
        $company = Company::create(['code' => 'TFA1', 'name' => 'TFA Mill', 'is_active' => true]);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'email' => 'tfa@example.com',
            'password' => bcrypt('secret123'),
        ]);

        // Enable 2FA
        $this->actingAs($user)
            ->post(route('two-factor.enable'))
            ->assertRedirect();

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);

        $secret = Crypt::decryptString($user->two_factor_secret);
        $code = app(TotpService::class)->codeAt($secret, time());

        // Confirm 2FA
        $this->actingAs($user)
            ->post(route('two-factor.confirm'), ['code' => $code])
            ->assertSessionHas('success');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());

        // Log out and sign in — should redirect to 2FA challenge
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'tfa@example.com',
            'password' => 'secret123',
        ])->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();

        // Submit valid TOTP code
        $this->post(route('two-factor.verify'), ['code' => $code])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);

        // Disable 2FA
        $this->delete(route('two-factor.disable'))
            ->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_archive_audits_command_exports_and_prunes_aged_rows(): void
    {
        Storage::fake('local');
        $company = Company::create(['code' => 'ARC1', 'name' => 'Archive Mill', 'is_active' => true]);

        $old = AuditLog::create([
            'company_id' => $company->id,
            'action' => 'created',
            'auditable_type' => 'staff',
            'auditable_id' => 1,
        ]);
        AuditLog::where('id', $old->id)->update(['created_at' => now()->subDays(400)]);

        $recent = AuditLog::create([
            'company_id' => $company->id,
            'action' => 'updated',
            'auditable_type' => 'staff',
            'auditable_id' => 1,
        ]);

        $this->artisan('erp:archive-audits', ['--days' => 365])
            ->assertExitCode(0);

        $this->assertDatabaseMissing('audit_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recent->id]);
        $this->assertNotEmpty(Storage::disk('local')->files('archives/audits'));
    }
}
