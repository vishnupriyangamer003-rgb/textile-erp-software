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

use App\Models\ApprovalRequest;
use App\Models\Company;
use App\Models\DocumentSequence;
use App\Models\ErpNotification;
use App\Models\ExportJob;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_every_non_public_route_requires_auth_middleware(): void
    {
        $publicNames = [
            'home',
            'login',
            'login.challenge',
            // Public tech-themed super-admin login portal (Phase 16.4) — must stay reachable while signed out.
            'superadmin.login',
            'superadmin.login.store',
            'two-factor.challenge',
            'two-factor.verify',
            'password.request',
            'password.email',
            'password.reset',
            'password.store',
            'storage.local',
            'storage.local.upload',
        ];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if ($uri === 'up' || $uri === 'login' || str_starts_with($uri, '_')) {
                continue;
            }

            $name = (string) $route->getName();
            if (in_array($name, $publicNames, true)) {
                continue;
            }

            $middlewares = $route->gatherMiddleware();
            $this->assertContains(
                'auth',
                $middlewares,
                "Route [{$name}] ({$uri}) is missing auth middleware.",
            );
        }
    }

    public function test_rate_limiters_are_configured_and_attached_to_uploads_and_exports(): void
    {
        $this->assertNotNull(RateLimiter::limiter('uploads'));
        $this->assertNotNull(RateLimiter::limiter('exports'));

        $routes = collect(Route::getRoutes());

        foreach (['quality.attachments.store', 'bom.attachments.store', 'production.attachments.store'] as $name) {
            $route = $routes->first(fn ($r) => $r->getName() === $name);
            $this->assertNotNull($route, "Missing route {$name}");
            $this->assertContains('throttle:uploads', $route->gatherMiddleware());
        }

        $exportRoute = $routes->first(fn ($r) => $r->getName() === 'reports.export');
        $this->assertNotNull($exportRoute);
        $this->assertContains('throttle:exports', $exportRoute->gatherMiddleware());
    }

    public function test_phase11_endpoints_enforce_company_and_user_isolation(): void
    {
        $companyA = Company::create(['name' => 'Alpha', 'code' => 'ALP']);
        $companyB = Company::create(['name' => 'Beta', 'code' => 'BET']);

        $adminA = User::factory()->create(['company_id' => $companyA->id]);
        $adminA->assignRole('admin');

        $adminB = User::factory()->create(['company_id' => $companyB->id]);
        $adminB->assignRole('admin');

        $approvalB = ApprovalRequest::create([
            'company_id' => $companyB->id,
            'request_number' => 'APR-000001',
            'module' => 'purchase',
            'approvable_type' => 'purchase_order',
            'approvable_id' => 1,
            'title' => 'Foreign approval',
            'status' => ApprovalRequest::STATUS_PENDING,
            'requested_by' => $adminB->id,
            'requested_at' => now(),
        ]);

        $seqB = DocumentSequence::create([
            'company_id' => $companyB->id,
            'document_type' => 'purchase_order',
            'prefix' => 'PO-',
            'next_number' => 1,
            'padding' => 6,
            'is_active' => true,
        ]);

        $exportB = ExportJob::create([
            'company_id' => $companyB->id,
            'user_id' => $adminB->id,
            'report_key' => 'stock_balance',
            'format' => 'csv',
            'idempotency_key' => sha1('foreign'),
            'status' => ExportJob::STATUS_COMPLETED,
            'disk' => 'local',
            'file_path' => 'exports/2/none.csv',
        ]);

        $notifB = ErpNotification::create([
            'company_id' => $companyB->id,
            'user_id' => $adminB->id,
            'type' => 'low_stock',
            'title' => 'Foreign alert',
        ]);

        $this->actingAs($adminA)->post("/approvals/{$approvalB->id}/approve")->assertForbidden();
        $this->actingAs($adminA)->put("/settings/sequences/{$seqB->id}", [
            'prefix' => 'X-',
            'next_number' => 99,
            'padding' => 6,
        ])->assertForbidden();
        $this->actingAs($adminA)->get("/reports/exports/{$exportB->id}/download")->assertForbidden();

        // Notification markRead refuses another user with flash error
        $this->actingAs($adminA)->post("/notifications/{$notifB->id}/read")
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertNull($notifB->fresh()->read_at);
    }

    public function test_web_responses_include_baseline_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }
}
