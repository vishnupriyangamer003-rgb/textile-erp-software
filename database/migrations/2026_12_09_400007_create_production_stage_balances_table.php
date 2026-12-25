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
 * Derived WIP balances (PLAN Phase 10, doc 12.4 "maintain stage-wise and
 * department-wise balance summaries that reconcile to the movement
 * ledger").
 *
 * ONE row per (company, order, stage, department) holding four separate
 * buckets — good / rework / rejected / scrap — so rework and scrap are
 * never mixed into good WIP (doc 12.4, PLAN invariant I1).
 *
 * The row is PURE DERIVED DATA: it must always equal the sum of its signed
 * `production_stage_entries` rows, so it is updated inside the very
 * transaction that writes the ledger — never on its own, never by hand.
 *
 * ⚠️ `department_id` is nullable and MySQL/MariaDB treat NULLs as DISTINCT
 * inside a unique index, so `psb_tuple_uniq` alone cannot stop two
 * NULL-department rows: `WipPostingService` must SELECT-then-INSERT inside
 * the locked transaction (the same discipline `StockPostingService` uses
 * for nullable `product_variant_id`/`location_id`). `department_id` is
 * RESTRICT on purpose — a department carrying WIP cannot be deleted out
 * from under its balance (doc §15 "WIP: department, stage and physical
 * location remain distinct").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stage_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('production_stage_id')->nullable()->constrained('production_stages')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();

            $table->decimal('good_quantity', 20, 6)->default(0);
            $table->decimal('rework_quantity', 20, 6)->default(0);
            $table->decimal('rejected_quantity', 20, 6)->default(0);
            $table->decimal('scrap_quantity', 20, 6)->default(0);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();

            $table->timestamps();

            $table->unique(
                ['company_id', 'production_order_id', 'production_stage_id', 'department_id'],
                'psb_tuple_uniq',
            );
            $table->index(['production_order_id', 'production_stage_id'], 'psb_order_stage_idx');
            $table->index(['company_id', 'production_stage_id'], 'psb_company_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stage_balances');
    }
};
