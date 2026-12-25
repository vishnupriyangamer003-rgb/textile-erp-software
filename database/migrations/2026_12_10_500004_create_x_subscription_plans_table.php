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
 * Phase 28.1 — `x_subscription_plans`: the plans a Super-Admin can put a
 * company on (PLAN Phase 28).
 *
 * A plan is a named BUNDLE, never a permission grant of its own: `module_bundle`
 * holds a subset of `config('superadmin.toggleable_modules')` keys (§6.5) and
 * `limits` a subset of the `x_tenant_limits` keys (§6.4). Both are merged into
 * the existing resolver output by `SuperAdminControlResolver::plan()`, where a
 * manually-set kill-switch or quota ALWAYS wins and is flagged
 * `manual_override = true` — a plan can never silently re-enable something a
 * Super-Admin deliberately turned off.
 *
 * Lives on the Super-Admin connection like every other x_* table and is audited
 * through `x_control_audits` (`control_area = 'plan'`), never `audit_logs`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_subscription_plans', function (Blueprint $table) {
            $table->id();
            // Stored uppercase; `Basic`, `STANDARD` and `standard` are one plan.
            $table->string('code', 40)->unique('xsp_code_uniq');
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->json('module_bundle')->nullable();
            $table->json('limits')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_subscription_plans');
    }
};
