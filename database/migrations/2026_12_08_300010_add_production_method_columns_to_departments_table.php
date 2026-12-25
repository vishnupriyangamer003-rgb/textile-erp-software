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
 * Department-level manufacturing method policy (PLAN Phase 9, doc 11.1
 * "departments or sections may configure permitted methods and defaults,
 * while both methods remain available at company level").
 *
 *  - `permitted_production_methods` (JSON array of method keys): null means
 *    no restriction - the company default (both methods) applies;
 *  - `default_production_method`: pre-selected method when an order is
 *    raised against this department.
 *
 * Validation lives in ProductionOrderService; this is configuration only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->json('permitted_production_methods')->nullable()->after('is_active');
            $table->string('default_production_method', 16)->nullable()->after('permitted_production_methods');
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn(['permitted_production_methods', 'default_production_method']);
        });
    }
};
