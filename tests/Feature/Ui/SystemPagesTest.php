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

namespace Tests\Feature\Ui;

use App\Models\Company;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SystemPagesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $superAdmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->company = Company::create(['code' => 'SYSP', 'name' => 'System Pages Mill', 'is_active' => true]);

        $this->superAdmin = User::factory()->create(['company_id' => $this->company->id]);
        $this->superAdmin->assignRole('super-admin');

        $this->admin = User::factory()->create(['company_id' => $this->company->id]);
        $this->admin->assignRole('admin');
    }

    public function test_all_branded_error_views_render_cleanly_without_stack_traces(): void
    {
        $codes = ['401', '403', '404', '419', '429', '500', '503'];

        foreach ($codes as $code) {
            $html = view("errors.{$code}", [
                'exception' => new HttpException((int) $code, 'Sample safe notice'),
            ])->render();

            $this->assertStringContainsString("HTTP {$code}", $html);
            $this->assertStringContainsString('TextileERP', $html);
            $this->assertStringNotContainsString('Stack trace:', $html);
            $this->assertStringNotContainsString('SQLSTATE', $html);
        }

        // 403 must never leak raw SQLSTATE messages
        $sqlHtml = view('errors.403', [
            'exception' => new HttpException(403, 'SQLSTATE[42S02]: Base table not found'),
        ])->render();
        $this->assertStringNotContainsString('SQLSTATE', $sqlHtml);
    }

    public function test_http_404_renders_branded_error_page(): void
    {
        $response = $this->actingAs($this->admin)->get('/this-route-does-not-exist-anywhere');

        $response->assertNotFound();
        $response->assertSee('We could not find that page');
        $response->assertSee('HTTP 404');
    }

    public function test_coming_soon_and_notice_system_pages_render_for_authenticated_users(): void
    {
        $this->actingAs($this->admin)
            ->get(route('system.coming-soon', ['feature' => 'analytics-hub']))
            ->assertOk()
            ->assertSee('Analytics Hub is on the way')
            ->assertSee('SOON');

        $this->actingAs($this->admin)
            ->get(route('system.suspended'))
            ->assertOk()
            ->assertSee('This company workspace is currently suspended');

        $this->actingAs($this->admin)
            ->get(route('system.maintenance'))
            ->assertOk()
            ->assertSee('System maintenance in progress');
    }

    public function test_system_status_page_is_super_admin_only_and_shows_live_checks(): void
    {
        $this->actingAs($this->admin)
            ->get(route('superadmin.system-status'))
            ->assertForbidden();

        $dashboard = $this->actingAs($this->admin)->get(route('dashboard'));
        $dashboard->assertOk()->assertDontSee('System Status');

        $superDashboard = $this->actingAs($this->superAdmin)->get(route('dashboard'));
        $superDashboard->assertOk()->assertSee('System Status');

        $statusPage = $this->actingAs($this->superAdmin)->get(route('superadmin.system-status'));
        $statusPage->assertOk();
        $statusPage->assertSee('System Health &amp; Status', false);
        $statusPage->assertSee('Connected');
        $statusPage->assertSee('PHP '.PHP_VERSION);
        $statusPage->assertSee('Pending:');
        $statusPage->assertSee('Failed:');
    }

    public function test_health_check_command_and_localization_files_exist(): void
    {
        $this->artisan('erp:health-check')->assertExitCode(0);

        foreach (['en', 'hi', 'gu', 'ta'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('erp.gst_invoices', __('erp.gst_invoices'));
        }
        app()->setLocale('en');
    }
}
