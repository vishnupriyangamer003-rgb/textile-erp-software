<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Re-runnable (idempotent): safe to run `php artisan db:seed` repeatedly (rule R3).
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        // Local demo logins — development only, never assume these exist in production.
        $demoUsers = [
            ['email' => 'admin@textileerp.test',   'name' => 'Super Admin', 'role' => 'super-admin'],
            ['email' => 'manager@textileerp.test', 'name' => 'Store Manager', 'role' => 'manager'],
            ['email' => 'operator@textileerp.test', 'name' => 'Line Operator',  'role' => 'operator'],
            ['email' => 'viewer@textileerp.test',  'name' => 'Read Only',      'role' => 'viewer'],
        ];

        foreach ($demoUsers as $demo) {
            $user = User::firstOrCreate(
                ['email' => $demo['email']],
                [
                    'name' => $demo['name'],
                    'password' => 'password', // hashed by the 'hashed' cast
                    'email_verified_at' => now(),
                ],
            );

            $user->syncRoles([$demo['role']]);
        }
    }
}
