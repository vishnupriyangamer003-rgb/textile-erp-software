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

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Single source of truth for the permission catalogue (doc §4 M1, §13.2, §16.1).
 *
 * Naming convention: "{module}.{action}"  e.g.  "inventory.view", "purchase.approve".
 * Re-runnable: every row is upserted, so `php artisan db:seed` is always safe.
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * Module => allowed actions for that module.
     *
     * @var array<string, array<int, string>>
     */
    public const MODULES = [
        'organisation' => ['view', 'create', 'update', 'delete'],
        'masters' => ['view', 'create', 'update', 'delete'],
        'units' => ['view', 'create', 'update', 'delete'],
        'inventory' => ['view', 'create', 'update', 'adjust'],
        'purchase' => ['view', 'create', 'update', 'approve', 'delete'],
        'quality' => ['view', 'create', 'update', 'approve'],
        'formulas' => ['view', 'create', 'update', 'approve'],
        'bom' => ['view', 'create', 'update', 'approve'],
        'sales' => ['view', 'create', 'update', 'approve', 'delete'],
        'production' => ['view', 'create', 'update', 'delete'],
        'wip' => ['view', 'create', 'update'],
        'reports' => ['view', 'export'],
        'approvals' => ['view', 'approve'],
        'audit' => ['view'],
        'settings' => ['view', 'update'],
        'staff' => ['view', 'create', 'update', 'delete'],
        'finance' => ['view', 'create', 'update', 'approve', 'delete'],
    ];

    /** Roles in ascending authority order. */
    public const ROLES = ['viewer', 'operator', 'manager', 'admin', 'super-admin'];

    /**
     * Which actions each role receives.
     *
     * @var array<string, array<int, string>>
     */
    private const ROLE_ACTIONS = [
        'viewer' => ['view', 'export'],
        'operator' => ['view', 'create', 'update'],
        'manager' => ['view', 'create', 'update', 'approve', 'export', 'adjust'],
        'admin' => ['view', 'create', 'update', 'delete', 'approve', 'export', 'adjust'],
        'super-admin' => ['view', 'create', 'update', 'delete', 'approve', 'export', 'adjust'],
    ];

    /**
     * Actions a role gets for ONE module only, beyond ROLE_ACTIONS
     * (PLAN Phase 22: managers run day-to-day HR, so a manager may also
     * delete staff rows — the only module where a manager gets `delete`;
     * RbacTest still pins manager without purchase/masters delete).
     *
     * @var array<string, array<string, array<int, string>>>
     */
    private const ROLE_MODULE_EXTRA = [
        'manager' => ['staff' => ['delete']],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // 1. Permissions
        foreach (self::MODULES as $module => $actions) {
            foreach ($actions as $action) {
                Permission::updateOrCreate(
                    ['name' => "{$module}.{$action}", 'guard_name' => 'web'],
                    ['description' => ucfirst($action).' '.$module],
                );
            }
        }

        // 2. Roles, mapped from ROLE_ACTIONS + ROLE_MODULE_EXTRA (a role gets
        //    an action only if the module offers it)
        foreach (self::ROLES as $roleName) {
            $role = Role::updateOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            $role->syncPermissions(self::permissionsFor($roleName));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Every permission name, in a stable order (used by tests and the settings UI).
     *
     * @return array<int, string>
     */
    public static function allPermissionNames(): array
    {
        $names = [];

        foreach (self::MODULES as $module => $actions) {
            foreach ($actions as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }

    /**
     * Permissions a named role must hold — used to assert the role model in tests.
     *
     * @return array<int, string>
     */
    public static function permissionsForRole(string $role): array
    {
        return self::permissionsFor($role);
    }

    /**
     * @return array<int, string>
     */
    private static function permissionsFor(string $role): array
    {
        $allowed = self::ROLE_ACTIONS[$role];
        $permissions = [];

        foreach (self::MODULES as $module => $actions) {
            foreach ($actions as $action) {
                if (in_array($action, $allowed, true)) {
                    $permissions[] = "{$module}.{$action}";
                }
            }
        }

        foreach (self::ROLE_MODULE_EXTRA[$role] ?? [] as $module => $actions) {
            foreach ($actions as $action) {
                $permissions[] = "{$module}.{$action}";
            }
        }

        return array_values(array_unique($permissions));
    }
}
