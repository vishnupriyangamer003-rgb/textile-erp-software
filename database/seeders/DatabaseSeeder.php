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

use App\Models\Branch;
use App\Models\Company;
use App\Models\Department;
use App\Models\Section;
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

        // Phase 3 — global unit catalogue (no company scope, seeded once).
        $this->call(UnitCatalogueSeeder::class);

        $company = $this->seedOrganisation();

        // Phase 2 tasks 2.5 & 2.6 — demo parties and dynamic masters per active company.
        $this->call(PartySeeder::class);
        $this->call(MasterSeeder::class);

        // Local demo logins — development only, never assume these exist in production.
        $demoUsers = [
            ['email' => 'superadmin@textileerp.test', 'username' => 'superadmin', 'name' => 'Developer Super-Admin', 'role' => 'super-admin'],
            ['email' => 'admin@textileerp.test', 'username' => 'admin', 'name' => 'Company Admin', 'role' => 'admin'],
            ['email' => 'manager@textileerp.test', 'username' => 'manager', 'name' => 'Store Manager', 'role' => 'manager'],
            ['email' => 'operator@textileerp.test', 'username' => 'operator', 'name' => 'Line Operator', 'role' => 'operator'],
            ['email' => 'viewer@textileerp.test', 'username' => 'viewer', 'name' => 'Read Only', 'role' => 'viewer'],
        ];

        foreach ($demoUsers as $demo) {
            $user = User::firstOrCreate(
                ['email' => $demo['email']],
                [
                    'name' => $demo['name'],
                    'username' => $demo['username'],
                    'password' => 'password', // hashed by the 'hashed' cast
                    'email_verified_at' => now(),
                    'company_id' => $company->id,
                ],
            );

            $user->forceFill([
                'name' => $demo['name'],
                'username' => $demo['username'],
            ])->save();

            $user->syncRoles([$demo['role']]);

            if ($user->company_id === null) {
                $user->forceFill(['company_id' => $company->id])->save();
            }
        }

        // Primary local login — username `root` (see LOGIN.txt).
        $this->call(RootUserSeeder::class);

        // Phase 3 — understandable dummy data (unit roles, product-specific
        // conversions, four package stories). Every entry above is idempotent
        // and so is this one, so `db:seed` can run repeatedly (rule R3).
        // It must come last: the package journal is attributed to `root`.
        $this->call(DemoDataSeeder::class);
    }

    /** Demo organisation tree: company → branch → departments → sections. */
    private function seedOrganisation(): Company
    {
        $company = Company::updateOrCreate(['code' => 'ARV'], [
            'name' => 'Aarav Textiles Pvt Ltd',
            'address' => 'Plot 14, Textile Park, Tiruppur',
            'phone' => '+91 98765 43210',
            'email' => 'info@aaravtextiles.test',
            'is_active' => true,
        ]);

        $branch = Branch::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'MILL1'],
            ['name' => 'Mill Road Unit', 'address' => 'Mill Road, Tiruppur', 'is_active' => true],
        );

        $weaving = Department::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'WEAV'],
            ['branch_id' => $branch->id, 'name' => 'Weaving', 'is_active' => true],
        );

        $dyeing = Department::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'DYE'],
            ['branch_id' => $branch->id, 'name' => 'Dyeing', 'is_active' => true],
        );

        Section::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'WARP'],
            ['department_id' => $weaving->id, 'name' => 'Warp section', 'is_active' => true],
        );

        Section::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'WEFT'],
            ['department_id' => $weaving->id, 'name' => 'Weft section', 'is_active' => true],
        );

        Section::updateOrCreate(
            ['company_id' => $company->id, 'code' => 'FIN1'],
            ['department_id' => $dyeing->id, 'name' => 'Finishing bay', 'is_active' => true],
        );

        return $company;
    }
}
