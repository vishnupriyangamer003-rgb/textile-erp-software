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

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Logical tests for the permission model (agent/PLAN.md §0 R2, §8 "Auth" row).
 * Every assertion here is a business rule from doc §13.2 / §16.1.
 */
class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_permission_catalogue_is_fully_seeded(): void
    {
        $expected = RolePermissionSeeder::allPermissionNames();

        $this->assertCount(count($expected), Permission::all());
        $this->assertSame($expected, array_values(array_unique($expected)), 'permission names must be unique');
    }

    public function test_all_five_roles_exist(): void
    {
        foreach (RolePermissionSeeder::ROLES as $role) {
            $this->assertDatabaseHas('roles', ['name' => $role, 'guard_name' => 'web']);
        }
    }

    /**
     * The core matrix: each role holds exactly the permissions it is supposed to.
     */
    public function test_each_role_has_exactly_its_permitted_permissions(): void
    {
        foreach (RolePermissionSeeder::ROLES as $roleName) {
            $role = Role::findByName($roleName);
            $actual = $role->permissions->pluck('name')->sort()->values()->all();
            $expected = collect(RolePermissionSeeder::permissionsForRole($roleName))->sort()->values()->all();

            $this->assertSame($expected, $actual, "Role [{$roleName}] has the wrong permission set");
        }
    }

    public function test_viewer_can_read_and_export_but_never_write(): void
    {
        $viewer = User::factory()->create();
        $viewer->assignRole('viewer');

        $this->assertTrue(Gate::forUser($viewer)->allows('inventory.view'));
        $this->assertTrue(Gate::forUser($viewer)->allows('reports.export'));

        $this->assertTrue(Gate::forUser($viewer)->denies('inventory.create'));
        $this->assertTrue(Gate::forUser($viewer)->denies('inventory.update'));
        $this->assertTrue(Gate::forUser($viewer)->denies('inventory.adjust'));
        $this->assertTrue(Gate::forUser($viewer)->denies('purchase.approve'));
        $this->assertTrue(Gate::forUser($viewer)->denies('organisation.delete'));
    }

    public function test_operator_can_create_but_not_approve_or_delete(): void
    {
        $operator = User::factory()->create();
        $operator->assignRole('operator');

        $this->assertTrue(Gate::forUser($operator)->allows('purchase.create'));
        $this->assertTrue(Gate::forUser($operator)->allows('production.update'));

        $this->assertTrue(Gate::forUser($operator)->denies('purchase.approve'));
        $this->assertTrue(Gate::forUser($operator)->denies('purchase.delete'));
        $this->assertTrue(Gate::forUser($operator)->denies('inventory.adjust'));
    }

    public function test_manager_can_approve_but_not_delete(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole('manager');

        $this->assertTrue(Gate::forUser($manager)->allows('purchase.approve'));
        $this->assertTrue(Gate::forUser($manager)->allows('inventory.adjust'));
        $this->assertTrue(Gate::forUser($manager)->allows('reports.export'));

        // Delete is reserved for admin/super-admin (doc §13.2: destructive actions are gated).
        $this->assertTrue(Gate::forUser($manager)->denies('purchase.delete'));
        $this->assertTrue(Gate::forUser($manager)->denies('masters.delete'));
    }

    public function test_admin_holds_every_defined_permission(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        foreach (RolePermissionSeeder::allPermissionNames() as $permission) {
            $this->assertTrue(Gate::forUser($admin)->allows($permission), "Admin must hold [{$permission}]");
        }
    }

    public function test_super_admin_bypasses_every_check_including_undefined_abilities(): void
    {
        $root = User::factory()->create();
        $root->assignRole('super-admin');

        // Even an ability that does not exist in the catalogue is granted by the Gate::before override.
        $this->assertTrue(Gate::forUser($root)->allows('anything.at.all'));
    }

    public function test_user_without_any_role_holds_no_permissions(): void
    {
        $bare = User::factory()->create();

        foreach (['inventory.view', 'purchase.create', 'reports.export'] as $permission) {
            $this->assertTrue(Gate::forUser($bare)->denies($permission));
        }
    }

    public function test_guest_cannot_reach_the_authenticated_area(): void
    {
        $response = $this->get('/dashboard');

        $response->assertRedirect('/login');
    }

    public function test_seeding_twice_is_idempotent(): void
    {
        $before = [
            Permission::count(),
            Role::count(),
        ];

        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame($before, [
            Permission::count(),
            Role::count(),
        ], 're-seeding must not duplicate roles or permissions');
    }
}
