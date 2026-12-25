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
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteAndViewIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_registered_route_targets_an_existing_controller_method(): void
    {
        $routes = Route::getRoutes();
        $missing = [];
        $checked = 0;

        foreach ($routes as $route) {
            $action = $route->getActionName();
            if ($action === 'Closure' || ! str_contains($action, '@')) {
                continue;
            }

            [$class, $method] = explode('@', $action, 2);
            $checked++;

            if (! class_exists($class) || ! method_exists($class, $method)) {
                $missing[] = "{$route->uri()} -> {$action}";
            }
        }

        $this->assertGreaterThan(50, $checked);
        $this->assertSame([], $missing, 'Missing controller actions detected: '.implode(', ', $missing));
    }

    public function test_all_controller_view_references_exist(): void
    {
        $controllerFiles = File::allFiles(app_path('Http/Controllers'));
        $missingViews = [];

        foreach ($controllerFiles as $file) {
            $contents = File::get($file->getPathname());
            if (preg_match_all("/\bview\(\s*'([a-zA-Z0-9_.-]+)'/", $contents, $matches)) {
                foreach ($matches[1] as $viewName) {
                    if (! view()->exists($viewName)) {
                        $missingViews[] = "{$file->getFilename()}: {$viewName}";
                    }
                }
            }
        }

        $this->assertSame([], $missingViews, 'Missing Blade views referenced in controllers: '.implode(', ', $missingViews));
    }

    public function test_edge_case_http_errors_never_leak_stack_traces_or_500s(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $company = Company::create(['code' => 'ERRT', 'name' => 'Error Test Mill', 'is_active' => true]);
        $viewer = User::factory()->create(['company_id' => $company->id]);
        $viewer->assignRole('viewer');

        // 404 unknown route
        $notFound = $this->actingAs($viewer)->get('/non-existent-module/invalid-id-99999');
        $notFound->assertNotFound();
        $notFound->assertDontSee('Stack trace:');

        // 403 unauthorized superadmin access
        $forbidden = $this->actingAs($viewer)->get(route('superadmin.index'));
        $forbidden->assertForbidden();
        $forbidden->assertDontSee('Stack trace:');

        // 405 wrong HTTP verb on POST-only route
        $methodNotAllowed = $this->actingAs($viewer)->get('/logout');
        $this->assertSame(405, $methodNotAllowed->getStatusCode());

        // 422 / validation error on empty POST without crashing 500
        $validation = $this->actingAs($viewer)->post('/login', []);
        $this->assertNotEquals(500, $validation->getStatusCode());
    }
}
