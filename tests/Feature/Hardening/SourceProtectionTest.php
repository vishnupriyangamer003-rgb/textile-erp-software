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

namespace Tests\Feature\Hardening;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SourceProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_protection_config_has_expected_defaults_and_owner(): void
    {
        $this->assertTrue((bool) config('protection.right_click_protection'));
        $this->assertTrue((bool) config('protection.devtools_shortcut_protection'));
        $this->assertTrue((bool) config('protection.devtools_detection'));
        $this->assertTrue((bool) config('protection.text_selection_protection'));
        $this->assertTrue((bool) config('protection.image_drag_protection'));
        $this->assertTrue((bool) config('protection.sensitive_response_cache_protection'));

        $this->assertSame('Vishnupriyan R', config('protection.owner.name'));
        $this->assertSame('vishnupriyanrenganathan@gmail.com', config('protection.owner.email'));
        $this->assertSame('https://vishnupriyanweb.free.nf/', config('protection.owner.website'));
    }

    public function test_guest_and_superadmin_login_pages_emit_protection_config_without_secrets(): void
    {
        $loginResponse = $this->get(route('login'));
        $loginResponse->assertOk();
        $loginResponse->assertSee('window.__ERP_PROTECTION__', false);
        $loginResponse->assertDontSee((string) config('app.key'), false);

        $superAdminResponse = $this->get(route('superadmin.login'));
        $superAdminResponse->assertOk();
        $superAdminResponse->assertSee('window.__ERP_PROTECTION__', false);
        $superAdminResponse->assertDontSee((string) config('app.key'), false);
    }

    public function test_authenticated_dashboard_emits_cache_control_headers_when_enabled(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('window.__ERP_PROTECTION__', false);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
        $this->assertSame('Sat, 01 Jan 2000 00:00:00 GMT', $response->headers->get('Expires'));
    }

    public function test_sensitive_cache_protection_can_be_disabled_via_config(): void
    {
        $user = User::factory()->create();

        config(['protection.sensitive_response_cache_protection' => false]);

        $response = $this->actingAs($user)->get(route('dashboard'));
        $response->assertOk();
        $this->assertNull($response->headers->get('Pragma'));
    }

    public function test_sensitive_files_are_not_accessible_via_application_routes_and_htaccess_blocks_them(): void
    {
        foreach (['/.env', '/.env.backup', '/.git/config', '/backup.sql', '/laravel.log'] as $path) {
            $resp = $this->get($path);
            $this->assertContains($resp->getStatusCode(), [403, 404], "Path {$path} must not be publicly served");
        }

        $htaccess = (string) file_get_contents(public_path('.htaccess'));
        $this->assertStringContainsString('Options -MultiViews -Indexes', $htaccess);
        $this->assertStringContainsString('Require all denied', $htaccess);
    }
}
