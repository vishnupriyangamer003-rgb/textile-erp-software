<?php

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

        // 2. Roles, mapped from ROLE_ACTIONS (a role gets an action only if the module offers it)
        foreach (self::ROLES as $roleName) {
            $role = Role::updateOrCreate(['name' => $roleName, 'guard_name' => 'web']);

            $allowed = self::ROLE_ACTIONS[$roleName];
            $permissions = [];

            foreach (self::MODULES as $module => $actions) {
                foreach ($actions as $action) {
                    if (in_array($action, $allowed, true)) {
                        $permissions[] = "{$module}.{$action}";
                    }
                }
            }

            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * All permission names, in a stable order (used by tests and the settings UI).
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
        $allowed = self::ROLE_ACTIONS[$role];
        $names = [];

        foreach (self::MODULES as $module => $actions) {
            foreach ($actions as $action) {
                if (in_array($action, $allowed, true)) {
                    $names[] = "{$module}.{$action}";
                }
            }
        }

        return $names;
    }
}
