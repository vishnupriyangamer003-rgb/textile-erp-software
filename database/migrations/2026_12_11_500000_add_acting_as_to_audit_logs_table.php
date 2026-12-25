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
 * Phase 27.4 — `audit_logs.acting_as` (additive, PLAN Phase 27).
 *
 * While a Super-Admin is visiting a company login ("Login As"), every business
 * audit row must still be attributed to the REAL actor — `user_id` — and the
 * person being viewed is recorded here instead of being mistaken for the
 * author. Nullable, so every row written before Phase 27 is unchanged.
 *
 * Additive only: the protected `create_audit_logs_table` migration is never
 * edited (same principle as the additive `users` columns in Phase 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->json('acting_as')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropColumn('acting_as');
        });
    }
};
