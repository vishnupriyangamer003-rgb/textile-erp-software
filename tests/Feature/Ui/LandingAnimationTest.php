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

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingAnimationTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_login_landing_renders_animated_textile_showcase_without_superadmin_leak(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertSee('erp-3d-stage', false)
            ->assertSee('<svg', false)
            ->assertSee('erp-thread-flow', false)
            ->assertSee('erp-float-slow', false)
            ->assertSee('$store.theme.toggle()', false)
            ->assertSee('x-data class="relative min-h-dvh', false)
            ->assertDontSee('superadmin-bg.jpg', false)
            ->assertDontSee('textile-3d-mill.jpg', false)
            ->assertDontSee('stitch.json', false)
            ->assertDontSee('/super-admin');
    }

    public function test_superadmin_login_landing_renders_animated_developer_telemetry(): void
    {
        $response = $this->get('/super-admin');

        $response->assertOk()
            ->assertSee('Developer Sign In')
            ->assertSee('developer-logo.png', false)
            ->assertSee('superadmin-bg.jpg', false)
            ->assertSee('$store.theme.toggle()', false)
            ->assertDontSee('superadmin-3d-core.jpg', false)
            ->assertDontSee('orbit.json', false);
    }
}
