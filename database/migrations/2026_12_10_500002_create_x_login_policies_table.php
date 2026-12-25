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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 26.1 — `x_login_policies`: the Super-Admin's sign-in rules for ONE company.
 *
 * One row per company (unique `company_id`), created lazily on the first save —
 * exactly like `x_retention_settings` — so no existing company ever needs a
 * backfill migration and a company with no row simply runs on the column
 * defaults below (which are also the resolver's graceful safe defaults).
 *
 * Every numeric column is clamped in code (`XLoginPolicy::CLAMPS`) as well as in
 * the FormRequest, because SQLite does not enforce the CHECK ranges MySQL would.
 *
 * Lives on the Super-Admin connection like every other x_* table — written
 * through `x_control_audits` (`control_area = 'login_policy'`), never
 * `audit_logs` (PLAN §6.1 principle 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_login_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->unique('xlp_company_uniq')
                ->constrained('companies')
                ->restrictOnDelete();
            $table->unsignedSmallInteger('password_min_length')->default(8);
            $table->unsignedSmallInteger('password_expiry_days')->nullable();
            $table->unsignedTinyInteger('lockout_attempts')->default(5);
            $table->unsignedSmallInteger('lockout_minutes')->default(15);
            $table->unsignedSmallInteger('session_minutes')->default(120);
            $table->boolean('allow_remember_me')->default(true);
            $table->boolean('require_change_on_first_login')->default(false);
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_login_policies');
    }
};
