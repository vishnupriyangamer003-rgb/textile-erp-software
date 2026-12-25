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
 * Rejected / reworked / scrapped lots at a stage (PLAN Phase 10, doc 14
 * "Routes and WIP → production_stage_rejections", doc 12.4 "record
 * rejection, rework, scrap and wastage independently from good WIP").
 *
 * One row per decision, ALWAYS paired with the ledger entry that moved the
 * quantity out of the good bucket (`entry_id`, RESTRICT) so the four WIP
 * buckets and this workbench can never disagree (invariant I1).
 *
 * `disposition` says what happens next:
 *   reject - stays out of production (kept visible for the quality story),
 *   rework - may be sent BACK onto the floor (`wip.rejections.dispose`),
 *   scrap   - leaves good WIP for good.
 *
 * `inspection_id` is `nullOnDelete`: the link to a Phase 6 inspection is
 * supplementary — the lot's quantity, reason and decision stay on THIS row
 * even if the inspection record is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stage_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('production_order_id')->constrained('production_orders')->restrictOnDelete();

            $table->foreignId('production_stage_id')->nullable()->constrained('production_stages')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('entry_id')->constrained('production_stage_entries')->restrictOnDelete();

            $table->string('disposition', 16);        // reject | rework | scrap
            $table->decimal('quantity', 20, 6);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->string('reason', 500);

            $table->foreignId('inspection_id')->nullable()->constrained('inspections')->nullOnDelete();
            $table->foreignId('detected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'production_order_id'], 'psr_company_order_idx');
            $table->index(['company_id', 'disposition'], 'psr_company_disp_idx');
            $table->index(['production_stage_id'], 'psr_stage_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stage_rejections');
    }
};
