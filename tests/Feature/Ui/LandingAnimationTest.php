<?php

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
            ->assertSee('erp-thread-flow', false)
            ->assertSee('erp-float-slow', false)
            ->assertSee('Live Mill Pipeline')
            ->assertSee('stitch.json', false)
            ->assertDontSee('/super-admin');
    }

    public function test_superadmin_login_landing_renders_animated_developer_telemetry(): void
    {
        $response = $this->get('/super-admin');

        $response->assertOk()
            ->assertSee('sa-orbit-ring', false)
            ->assertSee('sa-terminal-cursor', false)
            ->assertSee('superadmin@platform-core')
            ->assertSee('orbit.json', false);
    }
}
