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
 * Who is working an order's stage (PLAN Phase 10, doc 14 "Routes and WIP"
 * → `production_stage_assignments`).
 *
 * One LIVE row per order stage (unique `production_order_stage_id`): the
 * stage is handed to a responsible department / operator and moves through
 * pending → in_progress → blocked → completed. It is operational state, so
 * department/user FKs are `nullOnDelete` (reassigning is a normal action);
 * the ORDER FKs are RESTRICT because an assignment is meaningless without
 * the order stage it belongs to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stage_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();
            $table->foreignId('production_order_stage_id')->constrained('production_order_stages')->restrictOnDelete();

            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            $table->string('status', 16)->default('pending'); // pending | in_progress | blocked | completed
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamps();

            $table->unique(['production_order_stage_id'], 'psa_stage_uniq');
            $table->index(['company_id', 'production_order_id'], 'psa_company_order_idx');
            $table->index(['company_id', 'status'], 'psa_company_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stage_assignments');
    }
};
