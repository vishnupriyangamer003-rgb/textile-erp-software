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
 * Phase 28.1 — `x_company_plans`: which plan a company is on, and since when
 * (PLAN Phase 28).
 *
 * One row per company (`company_id` unique): a company is on at most one plan
 * at a time, so re-picking one UPDATES this row rather than stacking history —
 * the history lives in `x_control_audits` (`control_area = 'plan'`).
 *
 * `trial_ends_at` is nullable: `null` means a paid/normal plan with no
 * countdown. When it passes, Phase 28.3 flips the company to the existing
 * `read_only_freeze` status through the Phase 23/§6.2 machinery — no new
 * operational status is invented here.
 *
 * `plan_id` is `restrictOnDelete` on purpose: a plan with companies on it can
 * be deactivated (`is_active = false`) but never silently dropped from under
 * them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_company_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->unique('xcp_company_uniq')
                ->constrained('companies')
                ->restrictOnDelete();
            $table->foreignId('plan_id')
                ->constrained('x_subscription_plans')
                ->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('trial_ends_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_company_plans');
    }
};
