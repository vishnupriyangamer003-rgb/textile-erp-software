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
 * Phase 28.1 — `x_usage_counters`: cheap per-company usage tallies (PLAN
 * Phase 28.2).
 *
 * ONE row per `(company_id, metric, period)` — the composite unique index is
 * what makes `updateOrCreate` a single cheap statement instead of a
 * read-then-write race. `period` is a string so the same table serves every
 * cadence: `2026-12-12` for `orders_today`, `2026-12` for `exports_month`, and
 * `total` for counters that never roll over (`users`, `products`).
 *
 * Counters are ADVISORY: they make the usage panel responsive, but they never
 * gate a write on their own — the real gate stays
 * `SuperAdminControlResolver::assertWithinQuota()` reading the live counts.
 * That is why `value` is a plain bigint and not a source of truth.
 *
 * Only `updated_at` exists (no `created_at`): a counter row is a running total,
 * and its birth date is carried by `started_at` on `x_company_plans`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_usage_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')
                ->constrained('companies')
                ->restrictOnDelete();
            $table->string('metric', 40);
            $table->string('period', 10);
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamp('updated_at')->nullable();

            $table->unique(['company_id', 'metric', 'period'], 'xuc_company_metric_period_uniq');
            $table->index(['metric', 'period']);
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_usage_counters');
    }
};
