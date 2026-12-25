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
 * Stage-to-stage / department-to-department movement header (PLAN Phase 10,
 * doc 12.3/12.4: "reconcile both sides of a transfer and preserve the full
 * movement history").
 *
 * ONE row per move, written in the SAME transaction as the two signed legs
 * in `production_stage_entries` (source −quantity, destination +quantity,
 * both carrying `transfer_id`). The header exists so the UI can show a
 * single human-readable event ("120 m: Dyeing/Quality → Finishing/Dyeing")
 * while the ledger stays a flat, reconcilable list.
 *
 * Department STAY DISTINCT from stage (doc 12.2): a move may change the
 * stage, the department, or both — hence four separate columns, never one
 * combined "where to" field.
 *
 * Append-only history: no `updated_at`, no delete path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stage_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();

            $table->foreignId('source_stage_id')->nullable()->constrained('production_stages')->restrictOnDelete();
            $table->foreignId('destination_stage_id')->nullable()->constrained('production_stages')->restrictOnDelete();
            $table->foreignId('source_department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('destination_department_id')->nullable()->constrained('departments')->nullOnDelete();

            $table->decimal('quantity', 20, 6);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->boolean('is_partial')->default(false);

            $table->string('reason', 500)->nullable();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('transferred_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['company_id', 'production_order_id', 'created_at'], 'pst_company_order_idx');
            $table->index(['source_stage_id'], 'pst_source_stage_idx');
            $table->index(['destination_stage_id'], 'pst_dest_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stage_transfers');
    }
};
