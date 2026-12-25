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

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * The primary local login — username `root`.
 *
 * Development convenience only. The password is never committed: it is read
 * from ROOT_PASSWORD in .env (which is gitignored — see .gitignore), and
 * .env.example only carries an empty placeholder. LOGIN.txt at the repo root
 * documents the working value for this machine.
 *
 * Re-runnable (idempotent): the account is looked up by email, the username
 * and role are re-asserted, but the password is only set when the account is
 * first created — so reseeding never clobbers a password you have changed.
 */
class RootUserSeeder extends Seeder
{
    /** Login username accepted on the login form. */
    public const USERNAME = 'root';

    /**
     * Fallback used when ROOT_PASSWORD is absent from .env.
     *
     * Keeps a fresh clone seedable without a secret: the account still logs
     * in, it just uses the same password as the other demo users.
     */
    public const FALLBACK_PASSWORD = 'password';

    public function run(): void
    {
        // Roles must exist before one can be assigned. RolePermissionSeeder is
        // idempotent, so calling it keeps this seeder runnable on its own
        // (`php artisan db:seed --class=RootUserSeeder`).
        $this->call(RolePermissionSeeder::class);

        $user = User::firstOrNew(['email' => 'root@textileerp.test']);

        $user->name = 'Root Administrator';
        $user->username = self::USERNAME;
        $user->email_verified_at ??= now();

        if (! $user->exists) {
            $user->password = self::password(); // hashed by the 'hashed' cast
        }

        // company_id is not mass assignable, so set it explicitly. Without a
        // company the account still logs in — SetCurrentCompany treats that as
        // a valid first-run state — so a null result is not an error.
        if ($user->company_id === null) {
            $companyId = Company::query()->where('is_active', true)->value('id')
                ?? Company::query()->value('id');

            if ($companyId !== null) {
                $user->forceFill(['company_id' => $companyId]);
            }
        }

        $user->save();

        if (Role::query()->where('name', 'super-admin')->exists()) {
            $user->syncRoles(['super-admin']);
        }
    }

    /**
     * The root password, taken from ROOT_PASSWORD in .env.
     *
     * env() is safe here: seeders run under artisan in local/development,
     * where config is not cached (a cached config would return null for env()
     * outside config files, which is exactly why the fallback exists).
     *
     * An explicitly empty value is treated as "not configured" rather than as
     * a blank password, so a half-filled .env.example cannot lock you out.
     */
    private static function password(): string
    {
        $password = env('ROOT_PASSWORD');

        if (! is_string($password) || trim($password) === '') {
            return self::FALLBACK_PASSWORD;
        }

        return $password;
    }
}
