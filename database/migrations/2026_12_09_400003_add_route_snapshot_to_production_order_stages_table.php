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
 * Route snapshot columns on the per-order stage row (PLAN Phase 10,
 * decision D6: "a route never rewrites history").
 *
 * When an order is created from a route, the route's department, work
 * instructions, dependency, unit labels, quality checkpoint and the
 * partial/rework permissions are COPIED onto `production_order_stages`, so
 * editing the route afterwards changes future orders only and an in-flight
 * order keeps exactly the instructions it was started with.
 *
 * Every column is nullable → existing Phase 9 rows stay valid, no backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_order_stages', function (Blueprint $table) {
            $table->foreignId('production_route_stage_id')->nullable()
                ->constrained('production_route_stages')->nullOnDelete();
            $table->foreignId('department_id')->nullable()
                ->constrained('departments')->nullOnDelete();
            $table->unsignedBigInteger('depends_on_production_order_stage_id')->nullable();
            $table->foreign('depends_on_production_order_stage_id', 'pos_depends_on_stage_fk')
                ->references('id')->on('production_order_stages')->nullOnDelete();

            $table->string('work_instructions', 500)->nullable();
            $table->string('quality_checkpoint', 100)->nullable();
            $table->boolean('allows_partial')->nullable();
            $table->boolean('allows_rework')->nullable();
            $table->string('source_unit_label', 32)->nullable();
            $table->string('target_unit_label', 32)->nullable();

            $table->index(['company_id', 'department_id'], 'pos_company_dept_idx');
        });
    }

    public function down(): void
    {
        Schema::table('production_order_stages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_route_stage_id');
            $table->dropForeign('pos_depends_on_stage_fk');
            $table->dropColumn([
                'depends_on_production_order_stage_id',
                'department_id',
                'work_instructions',
                'quality_checkpoint',
                'allows_partial',
                'allows_rework',
                'source_unit_label',
                'target_unit_label',
            ]);
        });
    }
};
