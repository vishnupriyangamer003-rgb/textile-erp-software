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
 * Phase 23.1 — the display/report-only switch.
 *
 * `allow_crud` defaults to true so every existing company keeps working
 * unchanged; Super-Admin turns it off to hide Create/Edit/Delete buttons
 * and block writes for that company only (EnforceTenantControls).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->table('x_business_profiles', function (Blueprint $table) {
            $table->boolean('allow_crud')->default(true)->after('operational_status');
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->table('x_business_profiles', function (Blueprint $table) {
            $table->dropColumn('allow_crud');
        });
    }
};
