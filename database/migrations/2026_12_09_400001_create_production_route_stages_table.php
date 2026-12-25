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
 * Stage rows inside a route (PLAN Phase 10, doc 12.1 "a route defines the
 * sequence of stages, dependencies, responsible department, work
 * instructions, stage input/output units, quality checkpoints and
 * permitted rework or partial completion behaviour").
 *
 * `sort_order` IS the sequence — a dependency may only point at a row with
 * an EARLIER `sort_order` (validated in the FormRequest), which makes the
 * dependency graph acyclic by construction.
 *
 * `input_unit_id` / `output_unit_id` are INFORMATIONAL labels on the work
 * instruction only: WIP quantities are always kept in the order's
 * `stock_unit_id` (PLAN decision D2 — cross-stage unit conversion is out of
 * scope for Phase 10).
 *
 * `production_stage_id` is RESTRICT: a configured stage cannot disappear
 * from under a route. `department_id` is `nullOnDelete` because a route is
 * configuration — losing the responsible team must not lose the route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_route_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_route_id')->constrained('production_routes')->cascadeOnDelete();

            $table->foreignId('production_stage_id')->constrained('production_stages')->restrictOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('depends_on_route_stage_id')->nullable()
                ->constrained('production_route_stages')->nullOnDelete();

            $table->string('work_instructions', 500)->nullable();
            $table->foreignId('input_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->foreignId('output_unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->string('quality_checkpoint', 100)->nullable();

            $table->boolean('allows_partial')->default(true);
            $table->boolean('allows_rework')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['production_route_id', 'sort_order'], 'prs_route_sort_uniq');
            $table->unique(['production_route_id', 'production_stage_id'], 'prs_route_stage_uniq');
            $table->index(['company_id', 'production_stage_id'], 'prs_company_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_route_stages');
    }
};
