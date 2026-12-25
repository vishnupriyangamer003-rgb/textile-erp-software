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
 * Measured results of one inspection (PLAN Phase 6, M6).
 *
 * One row per criterion. `quality_criterion_id` points at the definition
 * while `criterion_name` / `data_type` / `unit_id` / `min_value` /
 * `max_value` are *copied* from it at read time: editing or retiring a
 * standard must never change what a past inspection recorded (PLAN §10
 * invariant 10 — historical snapshots retained).
 *
 * A reading is numeric (`measured_value`) or textual (`measured_text`);
 * `is_pass` is derived from the criterion band and stored so the verdict
 * cannot drift when the band is later edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('inspection_id')->constrained('inspections')->cascadeOnDelete();
            $table->foreignId('quality_criterion_id')->nullable()->constrained('quality_criteria')->restrictOnDelete();
            $table->string('criterion_name', 255);
            $table->string('data_type', 32)->default('decimal');
            $table->foreignId('unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->decimal('min_value', 20, 6)->nullable();
            $table->decimal('max_value', 20, 6)->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->decimal('measured_value', 20, 6)->nullable();
            $table->string('measured_text', 255)->nullable();
            $table->boolean('is_pass')->default(false);
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->unique(['inspection_id', 'quality_criterion_id'], 'irx_inspection_criterion_unique');
            $table->index(['company_id', 'is_pass'], 'irx_company_pass_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_results');
    }
};
